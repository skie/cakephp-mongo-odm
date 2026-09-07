<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Association\EmbedMany;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use ReflectionMethod;
use TestApp\Model\Collection\UsersEmbeddedCollection;
use TestApp\Model\Document\Address;

/**
 * Nested embed path hierarchy and top-down save routing.
 *
 * Three levels: user (root collection document) → addresses (EmbedMany) →
 * options (EmbedMany nested inside an address element). The nested `Options`
 * association is built on the Users collection; its database writes always
 * route through the owning address element up to the root user document.
 */
class EmbeddedNestedTest extends TestCase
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
    protected function users(string $alias = 'UsersNested'): BaseCollection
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
    protected function address(
        mixed $root,
        EmbedMany $addresses,
    ): Address {
        $element = new Address([
            '_id' => '000000000000000000000003',
            'city' => 'SF',
            'zip' => '94101',
        ]);
        $element->setEmbeddedParent($root, $addresses);

        return $element;
    }

    /**
     * Invokes a protected hierarchy helper on the association.
     *
     * @param object $association The association.
     * @param string $method The helper name.
     * @param mixed ...$args Method arguments.
     * @return mixed
     */
    protected function invoke(object $association, string $method, mixed ...$args): mixed
    {
        return (new ReflectionMethod($association, $method))->invoke($association, ...$args);
    }

    /**
     * Tests that single-level paths return the local key and nest detection is false.
     *
     * @return void
     */
    public function testSingleLevelPathAndNotNested(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $root = $users->get('000000000000000000000002');

        $this->assertSame('addresses', $this->invoke($addresses, 'getNestedPath', $root));
        $this->assertFalse($this->invoke($addresses, 'isNested', $root));
        $this->assertNull($this->invoke($addresses, 'getParentAssociation', $root));
    }

    /**
     * Tests that a nested parent resolves the dotted path and nest detection.
     *
     * @return void
     */
    public function testNestedPathHierarchy(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $this->assertSame('addresses.options', $this->invoke($options, 'getNestedPath', $element));
        $this->assertTrue($this->invoke($options, 'isNested', $element));
        $this->assertSame($addresses, $this->invoke($options, 'getParentAssociation', $element));
    }

    /**
     * Tests that hydration keeps the grandchild back-pointer chain (D4).
     *
     * @return void
     */
    public function testBackPointerPropagatesThroughNesting(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $hydrated = $options->hydrateEmbedded([['city' => 'Red', 'zip' => '1']], $element, []);
        $this->assertCount(1, $hydrated);
        $grandchild = $hydrated[0];
        $this->assertInstanceOf(Document::class, $grandchild);

        $marker = $grandchild->getEmbeddedParent();
        $this->assertNotNull($marker);
        $this->assertSame($element, $marker['parent']);
        $this->assertSame($options, $marker['association']);

        $parentMarker = $element->getEmbeddedParent();
        $this->assertNotNull($parentMarker);
        $this->assertSame($root, $parentMarker['parent']);
        $this->assertSame($addresses, $parentMarker['association']);
    }

    /**
     * Tests that a nested push persists through the root document write.
     *
     * @return void
     */
    public function testNestedSaveChildPushPersistsThroughRoot(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($element, $options);

        $this->assertTrue($options->saveChild($element, $option));
        $this->assertNotEmpty($option->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $persisted = $loaded->get('addresses')[0]['options'];
        $this->assertCount(1, $persisted);
        $this->assertSame('Red', $persisted[0]['city']);
        $this->assertSame($option->get('_id'), $persisted[0]['_id']);
    }

    /**
     * Tests that a nested save with an identity updates the element in place.
     *
     * @return void
     */
    public function testNestedSaveChildUpdatesByIdentity(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($element, $options);
        $this->assertTrue($options->saveChild($element, $option));

        $option->set('city', 'Blue');
        $this->assertTrue($options->saveChild($element, $option));

        $loaded = $users->get('000000000000000000000002');
        $persisted = $loaded->get('addresses')[0]['options'];
        $this->assertCount(1, $persisted);
        $this->assertSame('Blue', $persisted[0]['city']);
        $this->assertSame($option->get('_id'), $persisted[0]['_id']);
    }

    /**
     * Tests that a nested delete pulls the element from the nested array.
     *
     * @return void
     */
    public function testNestedDeleteChildPullsFromNestedArray(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $first = new Address(['city' => 'Red', 'zip' => '1']);
        $first->setEmbeddedParent($element, $options);

        $second = new Address(['city' => 'Blue', 'zip' => '2']);
        $second->setEmbeddedParent($element, $options);
        $this->assertTrue($options->saveChild($element, $first));
        $this->assertTrue($options->saveChild($element, $second));

        $this->assertTrue($options->deleteChild($element, $first));

        $loaded = $users->get('000000000000000000000002');
        $persisted = $loaded->get('addresses')[0]['options'];
        $this->assertCount(1, $persisted);
        $this->assertSame('Blue', $persisted[0]['city']);
        $this->assertSame($second->get('_id'), $persisted[0]['_id']);
    }

    /**
     * Tests that a nested clear writes an empty array through the root.
     *
     * @return void
     */
    public function testNestedClearEmbeddedWritesEmptyArray(): void
    {
        $users = $this->users();
        $addresses = $users->getAssociation('Addresses');
        $options = $this->options($users);
        $root = $users->get('000000000000000000000002');
        $element = $this->address($root, $addresses);

        $option = new Address(['city' => 'Red', 'zip' => '1']);
        $option->setEmbeddedParent($element, $options);
        $this->assertTrue($options->saveChild($element, $option));

        $this->assertTrue($options->clearEmbedded($element));

        $loaded = $users->get('000000000000000000000002');
        $this->assertSame([], $loaded->get('addresses')[0]['options']);
    }

    /**
     * Tests that a nested `EmbedOne` set persists through the root.
     *
     * @return void
     */
    public function testNestedEmbedOneSetPersistsThroughRoot(): void
    {
        $users = $this->users('UsersNestedOne');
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
        $this->assertNotEmpty($child->get('_id'));

        $loaded = $users->get('000000000000000000000002');
        $this->assertSame('Red', $loaded->get('addresses')[0]['spec']['city']);
        $this->assertSame($child->get('_id'), $loaded->get('addresses')[0]['spec']['_id']);
    }
}
