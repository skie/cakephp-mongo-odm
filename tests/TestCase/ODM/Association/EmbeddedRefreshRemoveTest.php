<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Cake\Validation\Validator;
use Crustum\Mongo\ODM\Association\Embedded;
use Crustum\Mongo\ODM\Association\EmbedMany;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * Nested refresh and identity-less removal paths of embedded associations.
 *
 * `refreshChild()` only runs when the mutated parent is itself embedded
 * (via `persistParent()`), so every refresh case builds a nested marker
 * chain. The validator exercised inside `refreshChild()` belongs to the
 * *parent* association, not the one `saveChild()` was called on.
 */
#[CoversClass(Embedded::class)]
class EmbeddedRefreshRemoveTest extends TestCase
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
    protected function users(string $alias): BaseCollection
    {
        return $this->getCollectionLocator()->get($alias, [
            'className' => UsersEmbeddedCollection::class,
        ]);
    }

    /**
     * Builds the nested `Options` association on the Users collection.
     *
     * @param \Crustum\Mongo\ODM\BaseCollection $users The Users collection.
     * @return \Crustum\Mongo\ODM\Association\EmbedMany
     */
    protected function options(BaseCollection $users): EmbedMany
    {
        return $users->embedMany('Options', [
            'documentClass' => Address::class,
            'propertyName' => 'options',
            'localKey' => 'options',
        ]);
    }

    /**
     * Builds an address element attached to the given root user.
     *
     * @param \Cake\Datasource\EntityInterface $root The root user document.
     * @param \Crustum\Mongo\ODM\Association\EmbedMany $addresses The Addresses association.
     * @return \TestApp\Model\Document\Address
     */
    protected function address(mixed $root, EmbedMany $addresses): Address
    {
        $element = new Address([
            '_id' => '000000000000000000000003',
            'city' => 'SF',
            'zip' => '94101',
        ]);
        $element->setEmbeddedParent($root, $addresses);

        return $element;
    }

    /**
     * Tests that a nested refresh rejects invalid parents through the parent validator.
     *
     * @return void
     */
    public function testNestedRefreshValidationFailure(): void
    {
        $users = $this->users('UsersRefreshValidator');
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);
        $element->set('city', '');

        $validator = new Validator();
        $validator->add('city', 'notBlank', ['rule' => 'notBlank']);

        $addresses->setEmbeddedValidator($validator);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($element, $options);

        $this->assertFalse($options->saveChild($element, $option));
        $this->assertNotEmpty($element->getErrors());

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(1, $loaded->get('addresses'));
        $this->assertSame('SF', $loaded->get('addresses')[0]['city']);
    }

    /**
     * Tests that a nested refresh stamps a missing identity.
     *
     * @return void
     */
    public function testNestedRefreshStampsMissingId(): void
    {
        $users = $this->users('UsersRefreshId');
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');

        $element = new Address(['city' => 'SF', 'zip' => '94101']);
        $element->setEmbeddedParent($root, $addresses);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($element, $options);

        $this->assertTrue($options->saveChild($element, $option));
        $this->assertNotEmpty($element->get('_id'));
        $this->assertNotEmpty($option->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(1, $loaded->get('addresses'));
    }

    /**
     * Tests that a refresh under a nested parent recurses through the chain.
     *
     * @return void
     */
    public function testNestedRefreshRecursesThroughNestedParent(): void
    {
        $users = $this->users('UsersRefreshNested');
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $level1 = new Address(['city' => 'Red', 'zip' => '1']);
        $level1->setEmbeddedParent($element, $options);
        $this->assertTrue($options->saveChild($element, $level1));

        $level2 = new Address(['city' => 'Blue', 'zip' => '2']);
        $level2->setEmbeddedParent($level1, $options);
        $this->assertTrue($options->saveChild($level1, $level2));

        $loaded = $users->get('000000000000000000000002');
        $persisted = $loaded->get('addresses')[0]['options'];
        $this->assertCount(1, $persisted);
        $this->assertSame('Red', $persisted[0]['city']);
        $this->assertCount(1, $persisted[0]['options']);
        $this->assertSame('Blue', $persisted[0]['options'][0]['city']);
    }

    /**
     * Tests that a refresh under an `EmbedOne` parent writes the whole field.
     *
     * @return void
     */
    public function testNestedRefreshWritesThroughEmbedOne(): void
    {
        $users = $this->users('UsersRefreshOne');
        $profileAssoc = $users->getAssociation('Profile');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000001');

        $profile = $root->get('profile');
        if (!($profile instanceof Document)) {
            $profile = new Address((array)$profile);
        }
        $profile->setEmbeddedParent($root, $profileAssoc);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($profile, $options);

        $this->assertTrue($options->saveChild($profile, $option));

        $loaded = $users->get('000000000000000000000001');
        $this->assertSame('Red', $loaded->get('profile')['options'][0]['city']);
    }

    /**
     * Tests that `dissociate()` removes the identical instance without identity.
     *
     * @return void
     */
    public function testDissociateRemovesSameInstanceWithoutId(): void
    {
        $users = $this->users('UsersDissociateInstance');
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $ghost = new Address(['city' => 'Ghost', 'zip' => '00000']);
        $parent->set('addresses', [$ghost]);

        $association->dissociate($parent, $ghost);

        $this->assertSame([], $parent->get('addresses'));
        $this->assertTrue($parent->isDirty('addresses'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertCount(1, $loaded->get('addresses'));
    }

    /**
     * Tests that `dissociate()` removes an equal-valued instance without identity.
     *
     * @return void
     */
    public function testDissociateRemovesEqualValuedInstanceWithoutId(): void
    {
        $users = $this->users('UsersDissociateValue');
        $association = $users->getAssociation('Addresses');
        $parent = $users->get('000000000000000000000002');

        $parent->set('addresses', [
            new Address(['city' => 'X', 'zip' => '1']),
            new Address(['city' => 'Y', 'zip' => '2']),
        ]);

        $association->dissociate($parent, new Address(['city' => 'X', 'zip' => '1']));

        $addresses = $parent->get('addresses');
        $this->assertCount(1, $addresses);
        $this->assertSame('Y', $addresses[0]['city']);
    }

    /**
     * Tests that a nested `EmbedOne` delete clears the field through the root.
     *
     * @return void
     */
    public function testNestedDeleteEmbedOneChild(): void
    {
        $users = $this->users('UsersDeleteOne');
        $addresses = $users->getAssociation('Addresses');
        $spec = $users->embedOne('Spec', [
            'documentClass' => Address::class,
            'propertyName' => 'spec',
            'localKey' => 'spec',
        ]);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $child = new Address(['city' => 'Red', 'zip' => '1']);
        $child->setEmbeddedParent($element, $spec);
        $this->assertTrue($spec->saveChild($element, $child));
        $this->assertTrue($spec->deleteChild($element, $child));

        $loaded = $users->get('000000000000000000000002');
        $this->assertEmpty($loaded->get('addresses')[0]['spec'] ?? null);
    }

    /**
     * Tests that a nested `EmbedOne` clear empties the field through the root.
     *
     * @return void
     */
    public function testNestedClearEmbedOne(): void
    {
        $users = $this->users('UsersClearOne');
        $addresses = $users->getAssociation('Addresses');
        $spec = $users->embedOne('Spec', [
            'documentClass' => Address::class,
            'propertyName' => 'spec',
            'localKey' => 'spec',
        ]);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $child = new Address(['city' => 'Red', 'zip' => '1']);
        $child->setEmbeddedParent($element, $spec);
        $this->assertTrue($spec->saveChild($element, $child));
        $this->assertTrue($spec->clearEmbedded($element));

        $loaded = $users->get('000000000000000000000002');
        $this->assertEmpty($loaded->get('addresses')[0]['spec'] ?? null);
    }
}
