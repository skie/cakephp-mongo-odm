<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * Tests filtered-read-then-save semantics for embedded associations.
 *
 * Read path (Database `$elemMatch`/dotted filters + `EagerLoader::dispatch()`
 * `buildPipeline()` stages + `ResultSet` hydration) filters *parent documents*:
 * the embedded array always hydrates whole. Root `save()` persists dirty
 * fields only (`BaseCollection::update()` iterates `getDirty()`), so reading
 * through a filter never endangers unread data — but a dirty embedded
 * property is always written as a whole tree (no merge option at root-save
 * level; `saveStrategy` governs `saveChild()` only).
 */
class EmbeddedReadSaveTest extends TestCase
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
    protected function users(string $alias = 'UsersReadSave'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that a filter + contain hydrates the whole embedded array.
     *
     * Filters select parent documents; they never trim array elements, and
     * hydration still attaches Documents with the parent back-pointer.
     *
     * @return void
     */
    public function testFilterThenContainHydratesFullArray(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->where(['addresses.city' => 'NYC'])
            ->contain(['Addresses'])
            ->first();

        $this->assertSame('mariano', $user->get('username'));
        $addresses = $user->get('addresses');
        $this->assertCount(2, $addresses);
        $this->assertContainsOnlyInstancesOf(Address::class, $addresses);
        $this->assertSame($user, $addresses[0]->getEmbeddedParent()['parent']);
    }

    /**
     * Tests that `matching()` with conditions filters parents server-side.
     *
     * Covers the `EagerLoader::dispatch()` → `Embedded::buildPipeline()`
     * (`$elemMatch`) stage path for embedded associations.
     *
     * @return void
     */
    public function testMatchingWithConditionsFiltersParents(): void
    {
        $users = $this->users();
        $result = $users->find()
            ->matching('Addresses', fn($query) => $query->where(['city' => 'NYC']))
            ->toArray();

        $this->assertCount(1, $result);
        $this->assertSame('mariano', $result[0]->get('username'));
    }

    /**
     * Tests that saving a filtered read with one edited scalar touches only it.
     *
     * @return void
     */
    public function testReadFilteredThenSaveWritesOnlyDirty(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->where(['addresses.city' => 'NYC'])
            ->contain(['Addresses'])
            ->first();

        $user->set('username', 'mariano2');
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano2', $loaded->get('username'));
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('NYC', $loaded->get('addresses')[0]['city']);
        $this->assertSame('LA', $loaded->get('addresses')[1]['city']);
    }

    /**
     * Tests that saving an untouched filtered read writes nothing.
     *
     * @return void
     */
    public function testSaveUntouchedFilteredReadWritesNothing(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->where(['addresses.city' => 'NYC'])
            ->contain(['Addresses'])
            ->first();

        $this->assertFalse($user->isDirty());
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano', $loaded->get('username'));
        $this->assertCount(2, $loaded->get('addresses'));
    }

    /**
     * Tests that a dirty embedded property replaces the whole tree on save.
     *
     * There is no "merge with unread rows" option at root-save level:
     * whatever the in-memory list holds becomes the persisted array.
     *
     * @return void
     */
    public function testDirtyEmbedPropertyReplacesWholeTree(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->where(['addresses.city' => 'NYC'])
            ->contain(['Addresses'])
            ->first();

        $user->set('addresses', [new Address(['city' => 'Berlin', 'zip' => '10115'])]);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(1, $loaded->get('addresses'));
        $this->assertSame('Berlin', $loaded->get('addresses')[0]['city']);
    }

    /**
     * Tests that a child save after a filtered read touches only the element.
     *
     * @return void
     */
    public function testFilteredChildSaveUpdatesOnlyElement(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->where(['addresses.city' => 'NYC'])
            ->contain(['Addresses'])
            ->first();

        $address = $user->get('addresses')[1];
        $this->assertInstanceOf(Document::class, $address);
        $address->set('city', 'San Diego');
        $this->assertNotFalse($users->save($address));

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('NYC', $loaded->get('addresses')[0]['city']);
        $this->assertSame('San Diego', $loaded->get('addresses')[1]['city']);

        $other = $users->get('000000000000000000000002');
        $this->assertSame('SF', $other->get('addresses')[0]['city']);
    }
}
