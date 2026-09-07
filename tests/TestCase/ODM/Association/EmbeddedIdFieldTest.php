<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use MongoDB\BSON\ObjectId;
use ReflectionMethod;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * Configurable `idField` + auto-id on embed insert.
 */
class EmbeddedIdFieldTest extends TestCase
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
     * A dedicated alias keeps `setIdField()` mutations isolated from the
     * other embed suites sharing the `Users` alias.
     *
     * @param string $alias Locator alias.
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(string $alias = 'UsersIdField'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that the default identity field is `_id`.
     *
     * @return void
     */
    public function testDefaultIdField(): void
    {
        $association = $this->users()->getAssociation('Addresses');

        $this->assertSame('_id', $association->getIdField());
    }

    /**
     * Tests that the `idField` option is forwarded via `embedMany()`.
     *
     * @return void
     */
    public function testIdFieldOptionForwarded(): void
    {
        $users = $this->users();
        $association = $users->embedMany('TagsUid', [
            'documentClass' => Address::class,
            'propertyName' => 'tags_uid',
            'idField' => 'uid',
        ]);

        $this->assertSame('uid', $association->getIdField());
    }

    /**
     * Tests that a pushed child gets an auto `_id` written back onto the entity.
     *
     * @return void
     */
    public function testSaveChildAutoGeneratesIdAndWritesBack(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');

        $address = new Address(['city' => 'Chicago', 'zip' => '60601']);
        $address->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $address));
        $this->assertNotEmpty($address->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('Chicago', $loaded->get('addresses')[1]['city']);
        $this->assertSame($address->get('_id'), $loaded->get('addresses')[1]['_id']);
    }

    /**
     * Tests that a custom `idField` matches the existing element for update.
     *
     * @return void
     */
    public function testCustomIdFieldMatchesForUpdate(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');
        $association->setIdField('uid');

        $address = new Address(['city' => 'Portland', 'zip' => '97201']);
        $address->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $address));
        $this->assertNotEmpty($address->get('uid'));
        $this->assertNull($address->get('_id'));

        $address->set('city', 'Seattle');
        $this->assertTrue($association->saveChild($parent, $address));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('Seattle', $loaded->get('addresses')[1]['city']);
        $this->assertSame($address->get('uid'), $loaded->get('addresses')[1]['uid']);
    }

    /**
     * Tests that resetting `idField` to null restores the `_id` default.
     *
     * @return void
     */
    public function testSetIdFieldNullResetsToDefault(): void
    {
        $association = $this->users()->getAssociation('Addresses');
        $association->setIdField('uid');
        $this->assertSame('uid', $association->getIdField());

        $association->setIdField(null);
        $this->assertSame('_id', $association->getIdField());
    }

    /**
     * Tests that `getEmbeddedId()` casts `ObjectId` and string identities.
     *
     * Pure unit test (no database round trip) covering the identity
     * normalization shared by `saveChild()` and the identity-keyed delete path.
     *
     * @return void
     */
    public function testGetEmbeddedIdHandlesObjectIdAndString(): void
    {
        $association = $this->users()->getAssociation('Addresses');
        $method = new ReflectionMethod($association, 'getEmbeddedId');

        $objectId = new ObjectId('000000000000000000000001');
        $this->assertSame('000000000000000000000001', $method->invoke($association, ['_id' => $objectId]));
        $this->assertSame('000000000000000000000002', $method->invoke($association, ['_id' => '000000000000000000000002']));
        $this->assertNull($method->invoke($association, []));

        $association->setIdField('uid');
        $this->assertSame('u1', $method->invoke($association, ['uid' => 'u1', '_id' => 'ignored']));
        $this->assertNull($method->invoke($association, ['_id' => '000000000000000000000001']));
    }

    /**
     * Tests that an `EmbedOne` child gets an auto `_id` written back.
     *
     * Covers the A4 whole-field-set branch (JsonField has no analog: its
     * one-to-one is a whole-column write without identity).
     *
     * @return void
     */
    public function testEmbedOneAutoGeneratesIdAndWritesBack(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Profile');

        $profile = new Address(['city' => 'Chicago', 'zip' => '60601']);
        $profile->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $profile));
        $this->assertNotEmpty($profile->get('_id'));

        $profile->set('city', 'Boston');
        $this->assertTrue($association->saveChild($parent, $profile));

        $loaded = $users->get('000000000000000000000002');
        $this->assertSame('Boston', $loaded->get('profile')['city']);
        $this->assertSame($profile->get('_id'), $loaded->get('profile')['_id']);
    }

    /**
     * Tests that an `EmbedOne` child honors a custom `idField`.
     *
     * @return void
     */
    public function testEmbedOneCustomIdField(): void
    {
        $users = $this->users('UsersIdFieldOne');
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Profile');
        $association->setIdField('uid');

        $profile = new Address(['city' => 'Chicago', 'zip' => '60601']);
        $profile->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $profile));
        $this->assertNotEmpty($profile->get('uid'));
        $this->assertNull($profile->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertSame($profile->get('uid'), $loaded->get('profile')['uid']);
    }

    /**
     * Tests that a custom-`idField` update leaves sibling elements untouched.
     *
     * Mirrors JsonField `testAppendSaveStrategyKeepsExistingRows` at the
     * positional-write level: two `uid` children are pushed, the first is
     * updated, and the second keeps its data and identity.
     *
     * @return void
     */
    public function testCustomIdFieldUpdateLeavesSiblingsUntouched(): void
    {
        $users = $this->users('UsersIdFieldSiblings');
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');
        $association->setIdField('uid');

        $first = new Address(['city' => 'Austin', 'zip' => '73301']);
        $first->setEmbeddedParent($parent, $association);

        $second = new Address(['city' => 'Denver', 'zip' => '80201']);
        $second->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $first));
        $this->assertTrue($association->saveChild($parent, $second));

        $first->set('city', 'Houston');
        $this->assertTrue($association->saveChild($parent, $first));

        $loaded = $users->get('000000000000000000000002');
        $addresses = $loaded->get('addresses');
        $this->assertCount(3, $addresses);
        $this->assertSame('Houston', $addresses[1]['city']);
        $this->assertSame($first->get('uid'), $addresses[1]['uid']);
        $this->assertSame('Denver', $addresses[2]['city']);
        $this->assertSame($second->get('uid'), $addresses[2]['uid']);
    }

    /**
     * Tests that pushes without identity still append (back-compat).
     *
     * @return void
     */
    public function testAbsentIdPushStillAppends(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');

        $first = new Address(['city' => 'Austin', 'zip' => '73301']);
        $first->setEmbeddedParent($parent, $association);

        $second = new Address(['city' => 'Denver', 'zip' => '80201']);
        $second->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $first));
        $this->assertTrue($association->saveChild($parent, $second));
        $this->assertNotSame($first->get('_id'), $second->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(3, $loaded->get('addresses'));
    }
}
