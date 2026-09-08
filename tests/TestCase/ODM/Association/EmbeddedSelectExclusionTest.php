<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\UsersEmbeddedCollection;

/**
 * Tests the `select()`-exclusion chain for embedded associations.
 *
 * A projected read is the blessed pagination pattern for documents with heavy
 * embed lists: narrow the projection, skip `contain()`, then a plain `save()`
 * of an untouched projected document can never harm the stored embeds, because
 * an absent property is never dirty and the dirty gate
 * (`AssociationCollection::save()` + `BaseCollection::update()`) only writes
 * dirty fields.
 *
 * Server side the projection reaches the wire (`options.projection` for find,
 * `$project` for aggregation); in memory `ResultSet::applySelectClause()` trims
 * the row, and a missing key skips embed hydration entirely, so the document
 * has no `[]` / `null` placeholder — the property is simply absent.
 *
 * Documented trap (cake parity): every projection that does not mention `_id`
 * is compiled with an implicit `_id => 0` server exclusion, so a projected
 * document has no primary key and cannot be saved — include `_id` explicitly
 * when a projected read must stay savable.
 */
class EmbeddedSelectExclusionTest extends TestCase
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
    protected function users(string $alias = 'UsersSelectExclusion'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that an exclude-style `select()` leaves the embed property absent.
     *
     * Only the excluded fields are dropped: the sibling embed (`profile`) and
     * scalar fields stay on the document, and the excluded property is neither
     * an empty list nor `null` — it is absent.
     *
     * The projection does not mention `_id`, so the implicit `_id => 0` server
     * exclusion also applies — see
     * {@see self::testProjectionWithoutPrimaryKeyCannotBeSaved()}.
     *
     * @return void
     */
    public function testSelectExcludeEmbedLeavesPropertyAbsent(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->select(['addresses' => 0])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertFalse($user->has('addresses'));
        $this->assertFalse($user->has('_id'));
        $this->assertNull($user->get('addresses'));
        $this->assertSame('mariano', $user->get('username'));
        $this->assertIsArray($user->get('profile'));
    }

    /**
     * Tests that an include-style `select()` with the primary key leaves embeds
     * absent.
     *
     * Embedded properties are not schema columns, so an explicit field list
     * never selects them: both embeds are absent while `_id` and the selected
     * scalars hydrate normally.
     *
     * @return void
     */
    public function testSelectIncludeWithPrimaryKeyLeavesEmbedsAbsent(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->select(['_id', 'username'])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertSame('000000000000000000000001', $user->get('_id'));
        $this->assertSame('mariano', $user->get('username'));
        $this->assertFalse($user->has('addresses'));
        $this->assertFalse($user->has('profile'));
    }

    /**
     * Tests that saving a projected read with a touched scalar keeps the stored
     * embeds byte-identical.
     *
     * The absent embed properties are never dirty, so the root save writes the
     * touched scalar only and neither embed list reaches the wire.
     *
     * @return void
     */
    public function testSaveAfterProjectedReadLeavesEmbedsByteIdentical(): void
    {
        $users = $this->users();
        $reference = $users->get('000000000000000000000001');
        $expectedAddresses = $reference->get('addresses');
        $expectedProfile = $reference->get('profile');

        $user = $users->find()
            ->select(['_id', 'username'])
            ->where(['username' => 'mariano'])
            ->first();
        $this->assertFalse($user->isDirty('addresses'));
        $this->assertFalse($user->isDirty('profile'));

        $user->set('username', 'mariano2');
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano2', $loaded->get('username'));
        $this->assertSame($expectedAddresses, $loaded->get('addresses'));
        $this->assertSame($expectedProfile, $loaded->get('profile'));
    }

    /**
     * Tests that a projection without `_id` produces an unsavable document.
     *
     * A projection that does not mention the primary key is compiled with an
     * implicit `_id => 0` server exclusion, so the hydrated document has no
     * `_id` and saving it throws — include `_id` explicitly when a projected
     * read must stay savable.
     *
     * @return void
     */
    public function testProjectionWithoutPrimaryKeyCannotBeSaved(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->select(['username'])
            ->where(['username' => 'mariano'])
            ->first();

        $this->assertSame('mariano', $user->get('username'));
        $this->assertFalse($user->has('_id'));
        $this->assertFalse($user->has('addresses'));
        $this->assertFalse($user->has('profile'));

        $user->set('username', 'mariano2');
        $this->expectException(InvalidArgumentException::class);
        $users->save($user);
    }
}
