<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Collection\UsersRootSaveCollection;
use TestApp\Model\Document\Address;

/**
 * Tests the root-save `saveStrategy` for embedded lists.
 *
 * `replace` (default) is the document-store semantic "what you hold is what
 * you get": a dirty embedded list is written whole and unmentioned elements
 * are dropped (Laravel parent-save parity). `append` (`EmbedMany` only)
 * merges the in-memory list into the stored array through
 * `Embedded::saveAssociated()` — identity matches replace in place,
 * identity-less elements are appended with an auto-generated `ObjectId`,
 * unmentioned stored elements are kept (`HasMany::saveAssociated()` contract).
 * `EmbedOne` ignores the strategy.
 */
class EmbeddedRootSaveStrategyTest extends TestCase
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
     * Resolves a Users collection variant under a dedicated locator alias.
     *
     * @param string $alias Locator alias.
     * @param string $className Collection class name.
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(string $alias, string $className): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => $className,
        ]);
    }

    /**
     * Tests that an `append` root save keeps stored elements not in memory.
     *
     * @return void
     */
    public function testAppendRootSaveKeepsUnmentionedElements(): void
    {
        $users = $this->users('UsersRootSave', UsersRootSaveCollection::class);
        $user = $users->get('000000000000000000000001');

        $berlin = new Address(['city' => 'Berlin', 'zip' => '10115']);
        $user->set('addresses', [$berlin]);
        $this->assertNotFalse($users->save($user));

        $this->assertNotEmpty($berlin->get('_id'), 'Appended element should get an auto identity.');
        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(3, $addresses);
        $this->assertSame('NYC', $addresses[0]['city']);
        $this->assertSame('LA', $addresses[1]['city']);
        $this->assertSame('Berlin', $addresses[2]['city']);
    }

    /**
     * Tests that an identity match updates the element in place.
     *
     * @return void
     */
    public function testAppendRootSaveUpdatesMatchedElementInPlace(): void
    {
        $users = $this->users('UsersRootSave2', UsersRootSaveCollection::class);
        $user = $users->find()
            ->contain(['Addresses'])
            ->where(['username' => 'mariano'])
            ->first();
        $addresses = $user->get('addresses');
        $this->assertCount(2, $addresses);

        $addresses[1]->set('city', 'San Diego');
        $user->setDirty('addresses', true);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $loadedAddresses = $loaded->get('addresses');
        $this->assertCount(2, $loadedAddresses);
        $this->assertSame('NYC', $loadedAddresses[0]['city']);
        $this->assertSame('San Diego', $loadedAddresses[1]['city']);
    }

    /**
     * Tests that a `replace` root save (default) drops unmentioned elements.
     *
     * @return void
     */
    public function testReplaceRootSaveDropsUnmentionedElements(): void
    {
        $users = $this->users('UsersReplaceSave', UsersEmbeddedCollection::class);
        $user = $users->get('000000000000000000000001');
        $user->set('addresses', [new Address(['city' => 'Berlin', 'zip' => '10115'])]);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('Berlin', $addresses[0]['city']);
    }

    /**
     * Tests that a `replace` root save with an empty list clears the list.
     *
     * @return void
     */
    public function testReplaceRootSaveWithEmptyListClears(): void
    {
        $users = $this->users('UsersReplaceSave2', UsersEmbeddedCollection::class);
        $user = $users->get('000000000000000000000001');
        $user->set('addresses', []);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame([], $loaded->get('addresses'));
    }

    /**
     * Tests that an `append` merge of an empty in-memory list writes nothing.
     *
     * @return void
     */
    public function testAppendWithEmptyListKeepsStoredElements(): void
    {
        $users = $this->users('UsersRootSave3', UsersRootSaveCollection::class);
        $user = $users->get('000000000000000000000001');
        $user->set('addresses', []);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(2, $loaded->get('addresses'));
    }

    /**
     * Tests that the dirty gate still skips clean embed properties.
     *
     * @return void
     */
    public function testCleanEmbedPropertyIsNeverWritten(): void
    {
        $users = $this->users('UsersRootSave4', UsersRootSaveCollection::class);
        $reference = $users->get('000000000000000000000001');
        $expectedAddresses = $reference->get('addresses');

        $user = $users->get('000000000000000000000001');
        $user->set('username', 'mariano2');
        $this->assertFalse($user->isDirty('addresses'));
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano2', $loaded->get('username'));
        $this->assertSame($expectedAddresses, $loaded->get('addresses'));
    }

    /**
     * Tests that `EmbedOne` ignores the root-save strategy.
     *
     * @return void
     */
    public function testEmbedOneIgnoresStrategy(): void
    {
        $users = $this->users('UsersRootSave5', UsersRootSaveCollection::class);
        $user = $users->get('000000000000000000000001');
        $user->set('profile', ['city' => 'Oslo', 'zip' => '0150']);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $profile = $loaded->get('profile');
        $this->assertSame('Oslo', $profile['city']);
    }
}
