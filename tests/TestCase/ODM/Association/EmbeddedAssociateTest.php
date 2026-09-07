<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * In-memory `associate()` / `dissociate()` without database writes.
 */
class EmbeddedAssociateTest extends TestCase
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
    protected function users(string $alias = 'UsersAssociate'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that `associate()` appends a new child with an auto identity.
     *
     * @return void
     */
    public function testAssociateNewAppendsWithAutoId(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $address = new Address(['city' => 'Austin', 'zip' => '73301']);
        $this->assertSame($address, $association->associate($parent, $address));

        $this->assertNotEmpty($address->get('_id'));
        $this->assertCount(2, $parent->get('addresses'));
        $this->assertSame($address, $parent->get('addresses')[1]);
        $this->assertTrue($parent->isDirty('addresses'));

        $marker = $address->getEmbeddedParent();
        $this->assertNotNull($marker);
        $this->assertSame($parent, $marker['parent']);
        $this->assertSame($association, $marker['association']);
    }

    /**
     * Tests that `associate()` replaces the identity-matched element in place.
     *
     * @return void
     */
    public function testAssociateExistingReplacesInPlace(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000001');

        $address = new Address([
            '_id' => '000000000000000000000002',
            'city' => 'San Diego',
            'zip' => '92101',
        ]);
        $association->associate($parent, $address);

        $addresses = $parent->get('addresses');
        $this->assertCount(2, $addresses);
        $this->assertSame('San Diego', $addresses[1]['city']);
        $this->assertSame('NYC', $addresses[0]['city']);
        $this->assertTrue($parent->isDirty('addresses'));
    }

    /**
     * Tests that `associate()` issues no database write by itself.
     *
     * @return void
     */
    public function testAssociateDoesNotWriteToDatabase(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $association->associate($parent, new Address(['city' => 'Austin', 'zip' => '73301']));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(1, $loaded->get('addresses'));
    }

    /**
     * Tests that an associated graph persists with a single root save.
     *
     * @return void
     */
    public function testAssociateThenSavePersists(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $association->associate($parent, new Address(['city' => 'Austin', 'zip' => '73301']));
        $this->assertNotFalse($users->save($parent));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('Austin', $loaded->get('addresses')[1]['city']);
    }

    /**
     * Tests that `associate()` on `EmbedOne` sets the whole field.
     *
     * @return void
     */
    public function testAssociateOneSetsField(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Profile');
        $parent = $users->get('000000000000000000000002');

        $profile = new Address(['city' => 'Chicago', 'zip' => '60601']);
        $association->associate($parent, $profile);

        $this->assertNotEmpty($profile->get('_id'));
        $this->assertSame($profile, $parent->get('profile'));
        $this->assertTrue($parent->isDirty('profile'));
        $this->assertSame($parent, $profile->getEmbeddedParent()['parent']);
    }

    /**
     * Tests that `dissociate()` by identity removes only the matched element.
     *
     * @return void
     */
    public function testDissociateManyById(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000001');

        $association->dissociate($parent, '000000000000000000000002');

        $addresses = $parent->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('NYC', $addresses[0]['city']);
        $this->assertTrue($parent->isDirty('addresses'));

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(2, $loaded->get('addresses'));
    }

    /**
     * Tests that `dissociate()` by instance removes an identity-less element.
     *
     * @return void
     */
    public function testDissociateManyByInstance(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $address = new Address(['city' => 'Austin', 'zip' => '73301']);
        $association->associate($parent, $address);
        $this->assertCount(2, $parent->get('addresses'));

        $association->dissociate($parent, $address);

        $addresses = $parent->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('SF', $addresses[0]['city']);
    }

    /**
     * Tests that `dissociate()` on `EmbedOne` clears the field.
     *
     * @return void
     */
    public function testDissociateOneClearsField(): void
    {
        $users = $this->users();
        $association = $users->getAssociation('Profile');
        $parent = $users->get('000000000000000000000001');

        $profile = new Address((array)$parent->get('profile'));
        $association->dissociate($parent, $profile);

        $this->assertNull($parent->get('profile'));
        $this->assertTrue($parent->isDirty('profile'));
    }
}
