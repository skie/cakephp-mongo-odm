<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Association\Embedded;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersNotSavedCollection;

/**
 * Tests the association-level `notSaved` never-save guard.
 *
 * A `notSaved` embedded association (Doctrine parity) hydrates normally but
 * never persists: insert data and the update dirty loop skip the property,
 * the root-save gate returns early, and child-scoped writes are no-ops —
 * in-memory mutations stay in memory.
 */
class EmbeddedNotSavedTest extends TestCase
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
     * Resolves the Users collection with the never-persisted profile embed.
     *
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(): BaseCollection
    {
        return $this->getCollectionLocator()->get('UsersNotSaved', [
            'className' => UsersNotSavedCollection::class,
        ]);
    }

    /**
     * Tests that the `notSaved` option configures the association.
     *
     * @return void
     */
    public function testNotSavedOptionConfiguresAssociation(): void
    {
        $users = $this->users();
        $profile = $users->getAssociation('Profile');
        $addresses = $users->getAssociation('Addresses');

        $this->assertInstanceOf(Embedded::class, $profile);
        $this->assertTrue($profile->isNotSaved());
        $this->assertInstanceOf(Embedded::class, $addresses);
        $this->assertFalse($addresses->isNotSaved());

        $profile->setNotSaved(false);
        $this->assertFalse($profile->isNotSaved());
        $profile->setNotSaved();
        $this->assertTrue($profile->isNotSaved());
    }

    /**
     * Tests that a notSaved embed is never written on insert.
     *
     * @return void
     */
    public function testNotSavedNeverPersistsOnInsert(): void
    {
        $users = $this->users();
        $user = $users->newDocument([
            'username' => 'newbie',
            'addresses' => [['city' => 'Rome', 'zip' => '00100']],
            'profile' => ['city' => 'Oslo', 'zip' => '0150'],
        ]);
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get($user->get('_id'));
        $this->assertSame('newbie', $loaded->get('username'));
        $this->assertCount(1, $loaded->get('addresses'));
        $this->assertFalse($loaded->has('profile'));
    }

    /**
     * Tests that a dirty notSaved embed never overwrites the stored value.
     *
     * @return void
     */
    public function testNotSavedNeverPersistsOnUpdate(): void
    {
        $users = $this->users();
        $user = $users->get('000000000000000000000001');
        $user->set('profile', ['city' => 'Oslo', 'zip' => '0150']);
        $user->set('username', 'mariano2');
        $this->assertNotFalse($users->save($user));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('mariano2', $loaded->get('username'));
        $this->assertSame('NYC', $loaded->get('profile')['city']);
        $this->assertCount(2, $loaded->get('addresses'));
    }

    /**
     * Tests that a child-scoped save on a notSaved embed never persists.
     *
     * @return void
     */
    public function testNotSavedChildSaveDoesNotPersist(): void
    {
        $users = $this->users();
        $user = $users->find()
            ->contain(['Profile'])
            ->where(['username' => 'mariano'])
            ->first();
        $profile = $user->get('profile');
        $this->assertInstanceOf(Document::class, $profile);
        $profile->set('city', 'Boston');
        $this->assertNotFalse($users->save($profile));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('NYC', $loaded->get('profile')['city']);
    }
}
