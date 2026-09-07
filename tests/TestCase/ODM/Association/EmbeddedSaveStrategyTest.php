<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Association\Embedded;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * `saveStrategy` consulted in `saveChild()`.
 */
class EmbeddedSaveStrategyTest extends TestCase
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
     * A dedicated alias keeps `setSaveStrategy()` mutations isolated from the
     * other embed suites sharing the `Users` alias.
     *
     * @param string $alias Locator alias.
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function users(string $alias = 'UsersSaveStrategy'): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Tests that the default strategy is `replace`.
     *
     * @return void
     */
    public function testDefaultSaveStrategyIsReplace(): void
    {
        $association = $this->users()->getAssociation('Addresses');

        $this->assertSame(Embedded::SAVE_REPLACE, $association->getSaveStrategy());
    }

    /**
     * Tests that the `saveStrategy` option is forwarded via `embedMany()`.
     *
     * @return void
     */
    public function testSaveStrategyOptionForwarded(): void
    {
        $users = $this->users();
        $association = $users->embedMany('TagsStrategy', [
            'documentClass' => Address::class,
            'propertyName' => 'tags_strategy',
            'saveStrategy' => 'append',
        ]);

        $this->assertSame(Embedded::SAVE_APPEND, $association->getSaveStrategy());
    }

    /**
     * Tests that an invalid strategy is rejected.
     *
     * @return void
     */
    public function testInvalidSaveStrategyThrows(): void
    {
        $association = $this->users()->getAssociation('Addresses');

        $this->expectException(InvalidArgumentException::class);
        $association->setSaveStrategy('merge');
    }

    /**
     * Tests that `replace` (default) updates the matched element in place.
     *
     * @return void
     */
    public function testReplaceUpdatesMatchedElementInPlace(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000001');
        $association = $users->getAssociation('Addresses');

        $address = new Address([
            '_id' => '000000000000000000000002',
            'city' => 'San Diego',
            'zip' => '92101',
        ]);
        $address->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $address));

        $loaded = $users->get('000000000000000000000001');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame('San Diego', $loaded->get('addresses')[1]['city']);
        $this->assertSame('NYC', $loaded->get('addresses')[0]['city']);
    }

    /**
     * Tests that `append` pushes a duplicate even with a carried identity.
     *
     * Append-duplicate semantics for event-log style lists: the same identity
     * appears twice instead of overwriting the matched element.
     *
     * @return void
     */
    public function testAppendPushesDuplicateWithSameIdentity(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000001');
        $association = $users->getAssociation('Addresses');
        $association->setSaveStrategy(Embedded::SAVE_APPEND);

        $address = new Address([
            '_id' => '000000000000000000000002',
            'city' => 'San Diego',
            'zip' => '92101',
        ]);
        $address->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $address));

        $loaded = $users->get('000000000000000000000001');
        $addresses = $loaded->get('addresses');
        $this->assertCount(3, $addresses);
        $this->assertSame('LA', $addresses[1]['city']);
        $this->assertSame('San Diego', $addresses[2]['city']);
        $this->assertSame($addresses[1]['_id'], $addresses[2]['_id']);
    }

    /**
     * Tests that `append` still auto-generates an identity when missing.
     *
     * @return void
     */
    public function testAppendAutoGeneratesMissingIdentity(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Addresses');
        $association->setSaveStrategy(Embedded::SAVE_APPEND);

        $address = new Address(['city' => 'Austin', 'zip' => '73301']);
        $address->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $address));
        $this->assertNotEmpty($address->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(2, $loaded->get('addresses'));
        $this->assertSame($address->get('_id'), $loaded->get('addresses')[1]['_id']);
    }

    /**
     * Tests that `EmbedOne` ignores the strategy (whole-field set either way).
     *
     * @return void
     */
    public function testEmbedOneIgnoresStrategy(): void
    {
        $users = $this->users();
        $parent = $users->get('000000000000000000000002');
        $association = $users->getAssociation('Profile');
        $association->setSaveStrategy(Embedded::SAVE_APPEND);

        $profile = new Address(['city' => 'Chicago', 'zip' => '60601']);
        $profile->setEmbeddedParent($parent, $association);

        $this->assertTrue($association->saveChild($parent, $profile));

        $loaded = $users->get('000000000000000000000002');
        $this->assertSame('Chicago', $loaded->get('profile')['city']);
        $this->assertSame($profile->get('_id'), $loaded->get('profile')['_id']);
    }
}
