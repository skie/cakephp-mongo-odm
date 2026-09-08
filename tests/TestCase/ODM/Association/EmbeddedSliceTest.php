<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * Tests the bounded embed preview (`selectSlice()` / `selectElemMatch()`).
 *
 * The composite projection `{_id: 1, field: {$slice|$elemMatch}}` puts exactly
 * the identity plus the partial list on the document. Pair with `contain()`
 * for embedded hydration — without it the property stays a raw array. The
 * query is read-only by default (the Doctrine partial-list warning as enforced
 * behavior): `save()` throws, and `readOnly(false)` opts into a whole-list
 * replace save.
 */
class EmbeddedSliceTest extends TestCase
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
    protected function users(string $alias = 'UsersSlice'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that a slice returns exactly N hydrated children with back-pointers.
     *
     * @return void
     */
    public function testSelectSliceReturnsBoundedHydratedList(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectSlice('addresses', 1)
            ->contain(['Addresses'])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertSame('000000000000000000000001', $user->get('_id'));
        $this->assertTrue($user->isReadOnly());
        $this->assertFalse($user->has('username'));
        $this->assertFalse($user->has('profile'));

        $addresses = $user->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertContainsOnlyInstancesOf(Document::class, $addresses);
        $this->assertSame('NYC', $addresses[0]->get('city'));
        $this->assertSame($user, $addresses[0]->getEmbeddedParent()['parent']);
    }

    /**
     * Tests that a slice with a skip offset reads from the offset.
     *
     * @return void
     */
    public function testSelectSliceWithSkip(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectSlice('addresses', 1, 1)
            ->contain(['Addresses'])
            ->where(['username' => 'mariano'])
            ->first();

        $addresses = $user->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertContainsOnlyInstancesOf(Document::class, $addresses);
        $this->assertSame('LA', $addresses[0]->get('city'));
    }

    /**
     * Tests that `$elemMatch` returns only the matched element.
     *
     * @return void
     */
    public function testSelectElemMatchReturnsMatchedElement(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectElemMatch('addresses', ['city' => 'LA'])
            ->contain(['Addresses'])
            ->where(['username' => 'mariano'])
            ->first();

        $addresses = $user->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertContainsOnlyInstancesOf(Document::class, $addresses);
        $this->assertSame('LA', $addresses[0]->get('city'));
    }

    /**
     * Tests that a `$elemMatch` without a match leaves the property absent.
     *
     * @return void
     */
    public function testSelectElemMatchWithoutMatchLeavesPropertyAbsent(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectElemMatch('addresses', ['city' => 'Rome'])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertFalse($user->has('addresses'));
    }

    /**
     * Tests that saving a sliced document throws without the opt-in.
     *
     * @return void
     */
    public function testSlicedDocumentSaveThrowsWithoutOptIn(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectSlice('addresses', 1)
            ->contain(['Addresses'])
            ->where(['username' => 'mariano'])
            ->first();
        $user->set('addresses', [$user->get('addresses')[0]]);

        try {
            $users->save($user);
            $this->fail('Saving a sliced document should throw.');
        } catch (InvalidArgumentException) {
        }

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('NYC', $loaded->get('addresses')[0]['city']);
        $this->assertSame('LA', $loaded->get('addresses')[1]['city']);
    }

    /**
     * Tests that the opt-in save writes the sliced list whole (replace).
     *
     * @return void
     */
    public function testOptInSaveWritesWhole(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectSlice('addresses', 1)
            ->readOnly(false)
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertFalse($user->isReadOnly());

        $user->set('addresses', [new Address(['city' => 'Berlin', 'zip' => '10115'])]);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('Berlin', $addresses[0]['city']);
    }

    /**
     * Tests that a sliced property stays a raw array without `contain()`.
     *
     * Hydration is contain-gated: the server still returns the sliced rows,
     * but without the containment they are never inflated to Documents.
     * Pair `selectSlice()` with `contain()` when hydrated children are needed.
     *
     * @return void
     */
    public function testSlicedPropertyStaysRawWithoutContain(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->selectSlice('addresses', 1)
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertTrue($user->isReadOnly());
        $addresses = $user->get('addresses');
        $this->assertIsArray($addresses);
        $this->assertCount(1, $addresses);
        $this->assertNotInstanceOf(Document::class, $addresses[0]);
        $this->assertSame('NYC', $addresses[0]['city']);
    }
}
