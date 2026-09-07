<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * `deleteChild()` keyed on the identity field.
 */
class EmbeddedDeleteTest extends TestCase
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
    protected function users(string $alias = 'UsersDelete'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that delete by a custom `idField` removes only the matched element.
     *
     * @return void
     */
    public function testDeleteByCustomIdFieldRemovesOnlyMatched(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');
        $association->setIdField('uid');

        $first = new Address(['city' => 'Austin', 'zip' => '73301']);
        $first->setEmbeddedParent($parent, $association);

        $second = new Address(['city' => 'Denver', 'zip' => '80201']);
        $second->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $first));
        $this->assertTrue($association->saveChild($parent, $second));
        $this->assertTrue($association->deleteChild($parent, $first));

        $loaded = $users->get('000000000000000000000002');
        $addresses = $loaded->get('addresses');
        $this->assertCount(2, $addresses);
        $this->assertSame('SF', $addresses[0]['city']);
        $this->assertSame('Denver', $addresses[1]['city']);
        $this->assertSame($second->get('uid'), $addresses[1]['uid']);
    }

    /**
     * Tests that delete with no identity falls back to value equality.
     *
     * Plain-array embeds (e.g. from a whole-document patch) carry no identity,
     * so the in-memory list is filtered by value instead of a `pull`.
     *
     * @return void
     */
    public function testDeleteWithNoIdFallsBackToValueEquality(): void
    {
        $users = $this->users('UsersDeleteFallback');
        $user = $users->newEmptyDocument();
        $user->set('username', 'fallback');
        $user->set('addresses', [
            ['city' => 'Austin', 'zip' => '73301'],
            ['city' => 'Denver', 'zip' => '80201'],
        ]);
        $this->assertNotFalse($users->save($user));

        $association = $users->getAssociation('Addresses');
        $this->assertTrue($association->deleteChild($user, new Address(['city' => 'Austin', 'zip' => '73301'])));

        $loaded = $users->find()->where(['username' => 'fallback'])->first();
        $this->assertCount(1, $loaded->get('addresses'));
        $this->assertSame('Denver', $loaded->get('addresses')[0]['city']);
    }

    /**
     * Tests that `EmbedOne` delete unsets the field.
     *
     * @return void
     */
    public function testEmbedOneDeleteUnsetsField(): void
    {
        $users = $this->users('UsersDeleteOne');
        $parent = $users->get('000000000000000000000001');
        $association = $users->getAssociation('Profile');

        $this->assertNotNull($parent->get('profile'));
        $this->assertTrue($association->deleteChild($parent, new Address((array)$parent->get('profile'))));

        $loaded = $users->get('000000000000000000000001');
        $this->assertNull($loaded->get('profile'));
    }

    /**
     * Tests that `clearEmbedded()` writes `[]` for many (Laravel `delete()` parity).
     *
     * @return void
     */
    public function testClearEmbeddedManyWritesEmptyArray(): void
    {
        $users = $this->users('UsersClearMany');
        $parent = $users->get('000000000000000000000001');
        $association = $users->getAssociation('Addresses');

        $this->assertTrue($association->clearEmbedded($parent));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame([], $loaded->get('addresses'));
    }

    /**
     * Tests that `clearEmbedded()` unsets the field for one (Laravel parity).
     *
     * @return void
     */
    public function testClearEmbeddedOneUnsetsField(): void
    {
        $users = $this->users('UsersClearOne');
        $parent = $users->get('000000000000000000000001');
        $association = $users->getAssociation('Profile');

        $this->assertTrue($association->clearEmbedded($parent));

        $loaded = $users->get('000000000000000000000001');
        $this->assertNull($loaded->get('profile'));
    }
}
