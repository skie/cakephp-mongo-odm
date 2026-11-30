<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Collection\UsersRootSaveCollection;
use TestApp\Model\Document\Address;

use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\in;
use function Crustum\Mongo\Database\Expression\like;

/**
 * Tests server-side trimming of `EmbedMany` lists via `contain()` conditions.
 *
 * A `contain()` closure with `where()` compiles into a `$filter` stage on the
 * embedded field (`Embedded::buildPipeline()`): parents are never filtered
 * (Cake parity — use `matching()` for that), the array is trimmed in the
 * pipeline, and a cond with no match yields `[]` (present-empty, unlike
 * `$elemMatch`, which omits the field).
 */
class EmbeddedFilterContainTest extends TestCase
{
    /**
     * Mongo fixtures.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.UsersEmbedded',
    ];

    /**
     * Resolves the Users collection under a dedicated locator alias.
     *
     * @param string $alias Locator alias.
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(string $alias = 'UsersFilter'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that `contain()` conditions trim the array without filtering parents.
     *
     * @return void
     */
    public function testContainTrimsArrayWithoutFilteringParents(): void
    {
        $users = $this->users();
        $result = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => 'LA'])])
            ->orderBy(['username' => 'ASC'])
            ->toArray();

        $this->assertCount(2, $result);
        [$mariano, $nate] = $result;

        $addresses = $mariano->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertContainsOnlyInstancesOf(Address::class, $addresses);
        $this->assertSame('LA', $addresses[0]->get('city'));
        $this->assertSame($mariano, $addresses[0]->getEmbeddedParent()['parent']);

        $this->assertTrue($nate->has('addresses'));
        $this->assertCount(0, $nate->get('addresses'));
    }

    /**
     * Tests that `matching()` alone filters parents and leaves the array untouched.
     *
     * A same-alias `contain()` claims the pipeline path first (pre-existing
     * dispatch behavior), so the combination is covered separately in the
     * plan follow-up — here `matching()` runs alone.
     *
     * @return void
     */
    public function testMatchingFiltersParentsArrayUntouched(): void
    {
        $users = $this->users();
        $result = $users->find()
            ->matching('Addresses', fn($query) => $query->where(['city' => 'NYC']))
            ->toArray();

        $this->assertCount(1, $result);
        $this->assertSame('mariano', $result[0]->get('username'));
        $this->assertFalse($result[0]->has('addresses'));
    }

    /**
     * Tests that a `$filter` with no match yields a present-empty list.
     *
     * @return void
     */
    public function testContainWithoutMatchYieldsEmptyList(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => 'Rome'])])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertTrue($user->has('addresses'));
        $this->assertSame([], $user->get('addresses'));
    }

    /**
     * Tests the operator surface of contain conditions.
     *
     * @return void
     */
    public function testContainOperatorSurface(): void
    {
        $users = $this->users();

        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['zip' => greaterThan('20000')])])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertCount(1, $user->get('addresses'));
        $this->assertSame('LA', $user->get('addresses')[0]->get('city'));

        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => in(['LA', 'Rome'])])])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertCount(1, $user->get('addresses'));
        $this->assertSame('LA', $user->get('addresses')[0]->get('city'));

        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => like('L%')])])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertCount(1, $user->get('addresses'));
        $this->assertSame('LA', $user->get('addresses')[0]->get('city'));
    }

    /**
     * Tests that OR/NOT condition groups trim the array server-side.
     *
     * @return void
     */
    public function testContainLogicalGroups(): void
    {
        $users = $this->users();

        $result = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['OR' => [['city' => 'LA'], ['city' => 'SF']]])])
            ->orderBy(['username' => 'ASC'])
            ->toArray();
        $this->assertCount(2, $result);
        $this->assertSame(['LA'], array_map(fn($a) => $a->get('city'), $result[0]->get('addresses')));
        $this->assertSame(['SF'], array_map(fn($a) => $a->get('city'), $result[1]->get('addresses')));

        $result = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['NOT' => ['city' => 'LA']])])
            ->orderBy(['username' => 'ASC'])
            ->toArray();
        $this->assertCount(2, $result);
        $this->assertSame(['NYC'], array_map(fn($a) => $a->get('city'), $result[0]->get('addresses')));
        $this->assertSame(['SF'], array_map(fn($a) => $a->get('city'), $result[1]->get('addresses')));
    }

    /**
     * Tests a nested logical group trims the array server-side.
     *
     * @return void
     */
    public function testContainNestedGroups(): void
    {
        $users = $this->users();

        $result = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where([
                'AND' => [
                    'OR' => [['city' => 'LA'], ['city' => 'SF']],
                    'zip' => '90001',
                ],
            ])])
            ->orderBy(['username' => 'ASC'])
            ->toArray();
        $this->assertCount(2, $result);
        $this->assertSame(['LA'], array_map(fn($a) => $a->get('city'), $result[0]->get('addresses')));
        $this->assertSame([], array_map(fn($a) => $a->get('city'), $result[1]->get('addresses')));
    }

    /**
     * Tests that saving a trimmed list follows the replace strategy.
     *
     * @return void
     */
    public function testTrimmedSaveWithReplaceRewritesWhole(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => 'LA'])])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertCount(1, $user->get('addresses'));

        $user->setDirty('addresses', true);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('LA', $addresses[0]['city']);
    }

    /**
     * Tests that saving a trimmed list follows the append strategy.
     *
     * @return void
     */
    public function testTrimmedSaveWithAppendMerges(): void
    {
        $users = $this->getCollectionLocator()->get('UsersFilterAppend', [
            'className' => UsersRootSaveCollection::class,
        ]);
        $user = $users->find()
            ->contain(['Addresses' => fn($query) => $query->where(['city' => 'LA'])])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertCount(1, $user->get('addresses'));

        $user->setDirty('addresses', true);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(2, $addresses);
        $cities = array_column($addresses, 'city');
        sort($cities);
        $this->assertSame(['LA', 'NYC'], $cities);
    }
}
