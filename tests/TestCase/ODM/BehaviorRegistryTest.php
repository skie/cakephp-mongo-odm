<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use BadMethodCallException;
use Cake\Core\Exception\CakeException;
use Closure;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\BehaviorRegistry;
use Crustum\Mongo\ODM\Exception\MissingBehaviorException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionFunction;
use TestApp\Model\MongoBehavior\SluggableBehavior;
use TestPlugin\Model\MongoBehavior\PersisterOneBehavior;

/**
 * Port of `Cake\Test\TestCase\ORM\BehaviorRegistryTest` for the ODM layer.
 *
 * @ported-from \Cake\Test\TestCase\ORM\BehaviorRegistryTest
 */
#[CoversClass(BehaviorRegistry::class)]
class BehaviorRegistryTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\ODM\BehaviorRegistry
     */
    protected $Behaviors;

    /**
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected $Collection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->Collection = new BaseCollection(['alias' => 'Articles', 'collection' => 'articles']);
        $this->Behaviors = new BehaviorRegistry($this->Collection);
        $this->setAppNamespace('TestApp');
    }

    protected function tearDown(): void
    {
        unset($this->Collection, $this->Behaviors);
        parent::tearDown();
    }

    public function testClassName(): void
    {
        $result = BehaviorRegistry::className('Sluggable');
        $this->assertSame(SluggableBehavior::class, $result);

        $result = BehaviorRegistry::className('TestPlugin.PersisterOne');
        $this->assertSame(PersisterOneBehavior::class, $result);

        $this->assertNull(BehaviorRegistry::className('NonExistent'));
    }

    public function testLoad(): void
    {
        $config = ['alias' => 'Sluggable', 'replacement' => '-'];
        $result = $this->Behaviors->load('Sluggable', $config);
        $this->assertInstanceOf(SluggableBehavior::class, $result);
        $this->assertEquals($config, $result->getConfig());

        $result = $this->Behaviors->load('TestPlugin.PersisterOne');
        $this->assertInstanceOf(PersisterOneBehavior::class, $result);

        $this->Behaviors->unload('PersisterOne');
        $config = ['className' => 'TestPlugin.PersisterOne'];
        $this->Behaviors->load('TestPlugin.PersisterOne', $config);
        $this->assertInstanceOf(PersisterOneBehavior::class, $this->Behaviors->get('PersisterOne'));
    }

    public function testLoadBindEvents(): void
    {
        $eventManager = $this->Collection->getEventManager();
        $result = $eventManager->listeners('Collection.beforeFind');
        $this->assertCount(0, $result);

        $sluggable = $this->Behaviors->load('Sluggable');
        $result = $eventManager->listeners('Collection.beforeFind');
        $this->assertSame([0], array_keys($result));
        $this->assertSame(['callable'], array_keys($result[0]));
        $this->assertInstanceOf(Closure::class, $result[0]['callable']);
        $callback = new ReflectionFunction($result[0]['callable']);
        $this->assertSame($sluggable, $callback->getClosureThis());
        $this->assertSame('beforeFind', $callback->getName());
    }

    public function testLoadEnabledFalse(): void
    {
        $eventManager = $this->Collection->getEventManager();
        $result = $eventManager->listeners('Collection.beforeFind');
        $this->assertCount(0, $result);

        $this->Behaviors->load('Sluggable', ['enabled' => false]);
        $result = $eventManager->listeners('Collection.beforeFind');
        $this->assertCount(0, $result);
    }

    public function testLoadPlugin(): void
    {
        $result = $this->Behaviors->load('TestPlugin.PersisterOne');

        $expected = PersisterOneBehavior::class;
        $this->assertInstanceOf($expected, $result);
        $this->assertInstanceOf($expected, $this->Behaviors->get('PersisterOne'));

        $this->Behaviors->unload('PersisterOne');

        $result = $this->Behaviors->load('TestPlugin.PersisterOne', ['foo' => 'bar']);
        $this->assertInstanceOf($expected, $result);
        $this->assertInstanceOf($expected, $this->Behaviors->get('PersisterOne'));
    }

    public function testLoadMissingClass(): void
    {
        $this->expectException(MissingBehaviorException::class);
        $this->Behaviors->load('DoesNotExist');
    }

    /**
     * Test load() duplicate method error
     */
    public function testLoadDuplicateMethodError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`TestApp\Model\MongoBehavior\DuplicateBehavior` contains duplicate method `slugify`'
        . ' which is already provided by `Sluggable`.');
        $this->Behaviors->load('Sluggable', [
            'implementedMethods' => ['slugify' => 'slugify'],
        ]);
        $this->Behaviors->load('Duplicate');
    }

    /**
     * Test load() duplicate method aliasing
     */
    public function testLoadDuplicateMethodAliasing(): void
    {
        $this->Behaviors->load('Tree');
        $this->Behaviors->load('Duplicate', [
            'implementedFinders' => [
                'renamed' => 'findChildren',
            ],
            'implementedMethods' => [
                'renamed' => 'slugify',
            ],
        ]);
        $this->assertTrue($this->Behaviors->hasMethod('renamed'));
    }

    /**
     * Test set()
     */
    public function testSet(): void
    {
        $this->Behaviors->set('Sluggable', new SluggableBehavior($this->Collection, [
            'replacement' => '_',
            'implementedMethods' => ['slugify' => 'slugify'],
        ]));

        $config = $this->Behaviors->get('Sluggable')->getConfig();
        $this->assertSame('_', $config['replacement']);
        $this->assertTrue($this->Behaviors->hasMethod('slugify'));
    }

    /**
     * test hasMethod()
     */
    public function testHasMethod(): void
    {
        $this->Behaviors->load('TestPlugin.PersisterOne', ['implementedMethods' => true]);
        $this->Behaviors->load('Sluggable', ['implementedMethods' => true]);

        $this->assertTrue($this->Behaviors->hasMethod('slugify'));
        $this->assertTrue($this->Behaviors->hasMethod('SLUGIFY'));

        $this->assertTrue($this->Behaviors->hasMethod('persist'));
        $this->assertTrue($this->Behaviors->hasMethod('PERSIST'));

        $this->assertFalse($this->Behaviors->hasMethod('__construct'));
        $this->assertFalse($this->Behaviors->hasMethod('config'));
        $this->assertFalse($this->Behaviors->hasMethod('implementedEvents'));

        $this->assertFalse($this->Behaviors->hasMethod('nope'));
        $this->assertFalse($this->Behaviors->hasMethod('beforeFind'));
        $this->assertFalse($this->Behaviors->hasMethod('noSlug'));
    }

    /**
     * Methods are not proxied unless the `implementedMethods` config is set.
     */
    public function testHasMethodNotEnabledByDefault(): void
    {
        $this->Behaviors->load('Sluggable');

        $this->assertFalse($this->Behaviors->hasMethod('slugify'));
    }

    /**
     * Test hasMethod() and call() with a numerically indexed list of method names.
     */
    public function testHasMethodWithNumericList(): void
    {
        $this->Behaviors->load('Sluggable', ['implementedMethods' => ['slugify']]);

        $this->assertTrue($this->Behaviors->hasMethod('slugify'));
        $this->assertSame('some-value', $this->Behaviors->call('slugify', ['some value']));
    }

    /**
     * test call()
     */
    public function testCall(): void
    {
        $this->Behaviors->load('Sluggable', ['implementedMethods' => true]);
        $return = $this->Behaviors->call('slugify', ['some value']);
        $this->assertSame('some-value', $return);
    }

    /**
     * Test errors on unknown methods.
     */
    public function testCallError(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Cannot call `nope`, it does not belong to any attached behavior.');
        $this->Behaviors->load('Sluggable', ['implementedMethods' => true]);
        $this->Behaviors->call('nope');
    }

    public function testLoadDuplicateFinderError(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Duplicate finder `children`.');
        $this->Behaviors->load('Tree');
        $this->Behaviors->load('Duplicate');
    }

    public function testLoadDuplicateFinderAliasing(): void
    {
        $this->Behaviors->load('Tree');
        $this->Behaviors->load('Duplicate', [
            'implementedFinders' => [
                'renamed' => 'findChildren',
            ],
        ]);
        $this->assertTrue($this->Behaviors->hasFinder('renamed'));
    }

    public function testHasFinder(): void
    {
        $this->Behaviors->load('Sluggable');

        $this->assertTrue($this->Behaviors->hasFinder('noSlug'));
        $this->assertTrue($this->Behaviors->hasFinder('noslug'));
        $this->assertTrue($this->Behaviors->hasFinder('NOSLUG'));

        $this->assertFalse($this->Behaviors->hasFinder('slugify'));
        $this->assertFalse($this->Behaviors->hasFinder('beforeFind'));
        $this->assertFalse($this->Behaviors->hasFinder('nope'));
    }

    public function testGetFinder(): void
    {
        $sluggable = $this->Behaviors->load('Sluggable');

        $return = $this->Behaviors->getFinder('noSlug');
        $this->assertInstanceOf(Closure::class, $return);
        $callback = new ReflectionFunction($return);
        $this->assertSame($sluggable, $callback->getClosureThis());
        $this->assertSame('findNoSlug', $callback->getName());
    }

    public function testGetFinderError(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Finder `nope` is not implemented by an attached behavior.');
        $this->Behaviors->load('Sluggable');
        $this->Behaviors->getFinder('nope');
    }

    public function testUnloadBehaviorThenGetFinder(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Finder `noslug` is not implemented by an attached behavior.');
        $this->Behaviors->load('Sluggable');
        $this->assertTrue($this->Behaviors->hasFinder('noSlug'));
        $this->Behaviors->unload('Sluggable');

        $this->assertFalse($this->Behaviors->hasFinder('noSlug'));
        $this->Behaviors->getFinder('noSlug');
    }

    /**
     * Test errors on unloaded behavior methods.
     */
    public function testUnloadBehaviorThenCall(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Cannot call `slugify`, it does not belong to any attached behavior.');
        $this->Behaviors->load('Sluggable', ['implementedMethods' => true]);

        $this->assertTrue($this->Behaviors->hasMethod('slugify'));
        $this->Behaviors->unload('Sluggable');

        $this->assertFalse($this->Behaviors->hasMethod('slugify'), 'should not have method anymore');
        $this->Behaviors->call('slugify');
    }

    public function testUnloadBehaviorThenReload(): void
    {
        $this->Behaviors->load('Sluggable');
        $this->Behaviors->unload('Sluggable');

        $this->assertEmpty($this->Behaviors->loaded());

        $this->Behaviors->load('Sluggable');

        $this->assertEquals(['Sluggable'], $this->Behaviors->loaded());
    }

    public function testUnload(): void
    {
        $this->Behaviors->load('Sluggable', ['implementedMethods' => true]);
        $this->assertTrue($this->Behaviors->hasFinder('noSlug'));
        $this->assertTrue($this->Behaviors->hasMethod('slugify'));

        $this->Behaviors->load('Validation', ['implementedMethods' => true]);
        $this->assertTrue($this->Behaviors->hasMethod('customValidationRule'));

        $this->Behaviors->unload('Validation');
        $this->Behaviors->unload('Sluggable');

        $this->assertEmpty($this->Behaviors->loaded());
        $this->assertCount(0, $this->Collection->getEventManager()->listeners('Collection.beforeFind'));
        $this->assertFalse($this->Behaviors->hasFinder('noSlug'));
        $this->assertFalse($this->Behaviors->hasFinder('noslug'));
        $this->assertFalse($this->Behaviors->hasMethod('customValidationRule'));
        $this->assertFalse($this->Behaviors->hasMethod('customvalidationrule'));
    }

    public function testUnloadUnknown(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Unknown object `Foo`');
        $this->Behaviors->unload('Foo');
    }

    public function testSetCollection(): void
    {
        $collection = new BaseCollection(['alias' => 'Users', 'collection' => 'users']);

        $this->Behaviors->setCollection($collection);
        $this->assertSame($collection->getEventManager(), $this->Behaviors->getEventManager());
    }
}
