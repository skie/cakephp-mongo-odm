<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Cake\Core\Exception\CakeException;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Behavior;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\MongoBehavior\Test2Behavior;
use TestApp\Model\MongoBehavior\Test3Behavior;
use TestApp\Model\MongoBehavior\TestBehavior;

/**
 * Port of `Cake\Test\TestCase\ORM\BehaviorTest` for the ODM layer.
 *
 * @ported-from \Cake\Test\TestCase\ORM\BehaviorTest
 */
#[CoversClass(Behavior::class)]
class BehaviorTest extends TestCase
{
    public function testConstructor(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $config = ['key' => 'value'];
        $behavior = new TestBehavior($collection, $config);
        $this->assertEquals($config, $behavior->getConfig());
    }

    public function testGetCollection(): void
    {
        $collection = Mockery::mock(BaseCollection::class);

        $behavior = new TestBehavior($collection);
        $this->assertSame($collection, $behavior->collection());
    }

    public function testReflectionCache(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection);
        $expected = [
            'foo' => 'findFoo',
        ];
        $this->assertEquals($expected, $behavior->testReflectionCache());
    }

    public function testImplementedEvents(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new TestBehavior($collection);
        $expected = [
            'Collection.beforeFind' => 'beforeFind',
            'Collection.afterSaveCommit' => 'afterSaveCommit',
            'Collection.buildRules' => 'buildRules',
            'Collection.beforeRules' => 'beforeRules',
            'Collection.afterRules' => 'afterRules',
            'Collection.afterDeleteCommit' => 'afterDeleteCommit',
        ];
        $this->assertEquals($expected, $behavior->implementedEvents());
    }

    public function testImplementedEventsWithPriority(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new TestBehavior($collection, ['priority' => 10]);
        $expected = [
            'Collection.beforeFind' => [
                'priority' => 10,
                'callable' => 'beforeFind',
            ],
            'Collection.afterSaveCommit' => [
                'priority' => 10,
                'callable' => 'afterSaveCommit',
            ],
            'Collection.beforeRules' => [
                'priority' => 10,
                'callable' => 'beforeRules',
            ],
            'Collection.afterRules' => [
                'priority' => 10,
                'callable' => 'afterRules',
            ],
            'Collection.buildRules' => [
                'priority' => 10,
                'callable' => 'buildRules',
            ],
            'Collection.afterDeleteCommit' => [
                'priority' => 10,
                'callable' => 'afterDeleteCommit',
            ],
        ];
        $this->assertEquals($expected, $behavior->implementedEvents());
    }

    public function testImplementedFinders(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection);
        $expected = [
            'foo' => 'findFoo',
        ];
        $this->assertEquals($expected, $behavior->implementedFinders());
    }

    public function testImplementedFindersAliased(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedFinders' => [
                'aliased' => 'findFoo',
            ],
        ]);
        $expected = [
            'aliased' => 'findFoo',
        ];
        $this->assertEquals($expected, $behavior->implementedFinders());
    }

    public function testImplementedFindersDisabled(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedFinders' => [],
        ]);
        $this->assertEquals([], $behavior->implementedFinders());
    }

    /**
     * testImplementedMethods
     */
    public function testImplementedMethods(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection);
        $expected = [
            'dosomething' => 'dosomething',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * testImplementedMethodsAliased
     */
    public function testImplementedMethodsAliased(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => [
                'aliased' => 'doSomething',
            ],
        ]);
        $expected = [
            'aliased' => 'dosomething',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * testImplementedMethodsDisabled
     */
    public function testImplementedMethodsDisabled(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => [],
        ]);
        $expected = [];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * Methods are not proxied unless the `implementedMethods` config is set.
     */
    public function testImplementedMethodsNotEnabledByDefault(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection);
        $this->assertEquals([], $behavior->implementedMethods());
    }

    /**
     * When `implementedMethods` config is `true` the methods are derived using reflection.
     */
    public function testImplementedMethodsResolvedWithReflection(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection, [
            'implementedMethods' => true,
        ]);
        $expected = [
            'dosomething' => 'dosomething',
            'testreflectioncache' => 'testreflectioncache',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * Numerically indexed lists of method names are normalized to a map
     * where each value is also used as its key.
     */
    public function testImplementedMethodsNumericList(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection, [
            'implementedMethods' => ['doSomething', 'aliased' => 'doSomething'],
        ]);
        $expected = [
            'dosomething' => 'dosomething',
            'aliased' => 'dosomething',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * Numerically indexed lists work for behaviors that also have a default
     * method map, with the list entries taking precedence.
     */
    public function testImplementedMethodsNumericListWithDefaultMap(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => ['doSomething'],
        ]);
        $expected = [
            'dosomething' => 'dosomething',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * Alias keys and method names are lowercased in the generated map
     * as method resolution is case-insensitive.
     */
    public function testImplementedMethodsAreLowercased(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection, [
            'implementedMethods' => ['DoAlias' => 'DoSomething'],
        ]);
        $expected = [
            'doalias' => 'dosomething',
        ];
        $this->assertEquals($expected, $behavior->implementedMethods());
    }

    /**
     * The generated map is memoized on first read, later changes to the
     * `implementedMethods` config do not refresh it.
     */
    public function testImplementedMethodsCachedAfterFirstRead(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test3Behavior($collection, [
            'implementedMethods' => ['DoAlias' => 'DoSomething'],
        ]);
        $this->assertSame(['doalias' => 'dosomething'], $behavior->implementedMethods());

        $behavior->setConfig('implementedMethods', ['other' => 'doSomething'], false);
        $this->assertSame(['doalias' => 'dosomething'], $behavior->implementedMethods());
    }

    public function testVerifyConfig(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection);
        $behavior->verifyConfig();
        $this->assertTrue(true, 'No exception thrown');
    }

    public function testVerifyConfigImplementedFindersOverridden(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedFinders' => [
                'aliased' => 'findFoo',
            ],
        ]);
        $behavior->verifyConfig();
        $this->assertTrue(true, 'No exception thrown');
    }

    public function testVerifyImplementedFindersInvalid(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('The method `findNotDefined` is not callable on class `' . Test2Behavior::class . '`');
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedFinders' => [
                'aliased' => 'findNotDefined',
            ],
        ]);
        $behavior->verifyConfig();
    }

    public function testVerifyConfigImplementedMethodsOverridden(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => [
                'aliased' => 'doSomething',
            ],
        ]);
        $behavior->verifyConfig();
        $this->assertTrue(true, 'No exception thrown');
    }

    /**
     * `implementedMethods` set to `true` resolves the methods using reflection,
     * so there is nothing to verify.
     */
    public function testVerifyConfigImplementedMethodsReflection(): void
    {
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => true,
        ]);
        $behavior->verifyConfig();
        $this->assertTrue(true, 'No exception thrown');
    }

    /**
     * testVerifyImplementedMethodsInvalid
     */
    public function testVerifyImplementedMethodsInvalid(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('The method `iDoNotExist` is not callable on class `' . Test2Behavior::class . '`');
        $collection = Mockery::mock(BaseCollection::class);
        $behavior = new Test2Behavior($collection, [
            'implementedMethods' => [
                'aliased' => 'iDoNotExist',
            ],
        ]);
        $behavior->verifyConfig();
    }
}
