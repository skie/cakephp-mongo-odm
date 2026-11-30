<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Adapter;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\Adapter\AdapterFactory;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;
use Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper;
use Crustum\Mongo\Migration\Db\Adapter\CakeMongoAdapter;
use Crustum\Mongo\Migration\Db\Adapter\RecordingAdapter;
use Crustum\Mongo\Migration\Db\Adapter\TimedOutputAdapter;
use Crustum\Mongo\Migration\Db\Adapter\WrapperInterface;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the migration adapter registry.
 */
#[CoversClass(AdapterFactory::class)]
class AdapterFactoryTest extends TestCase
{
    /**
     * Test the instance is a singleton with built-ins registered.
     *
     * @return void
     */
    public function testInstanceHasBuiltIns(): void
    {
        $factory = AdapterFactory::instance();

        $this->assertSame($factory, AdapterFactory::instance());
        $this->assertInstanceOf(
            RecordingAdapter::class,
            $factory->getWrapper('record', new FakeAdapter()),
        );
        $this->assertInstanceOf(
            TimedOutputAdapter::class,
            $factory->getWrapper('timed', new FakeAdapter()),
        );
    }

    /**
     * Test the mongo built-in resolves through the manager factory.
     *
     * @return void
     */
    public function testMongoAdapterBuiltIn(): void
    {
        $adapter = AdapterFactory::instance()->getAdapter('mongo', ['connection' => 'test_mongo']);

        $this->assertInstanceOf(CakeMongoAdapter::class, $adapter);
    }

    /**
     * Test a custom adapter and wrapper can be registered and resolved.
     *
     * @return void
     */
    public function testRegisterCustomAdapterAndWrapper(): void
    {
        $fake = new FakeAdapter();
        $wrapper = new class ($fake) extends AdapterWrapper implements WrapperInterface {
        };
        $factory = AdapterFactory::instance();
        $factory->registerAdapter('stub', static fn(array $options): AdapterInterface => $fake);
        $factory->registerWrapper('stub', $wrapper::class);

        $this->assertSame($fake, $factory->getAdapter('stub', []));
        $this->assertInstanceOf(
            $wrapper::class,
            $factory->getWrapper('stub', $fake),
        );
    }

    /**
     * Test registering a non-adapter class throws.
     *
     * @return void
     */
    public function testRegisterAdapterFailure(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(static::class);

        AdapterFactory::instance()->registerAdapter('bad', static::class);
    }

    /**
     * Test resolving an unknown adapter throws.
     *
     * @return void
     */
    public function testGetAdapterFailure(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Adapter "nope" has not been registered');

        AdapterFactory::instance()->getAdapter('nope', []);
    }

    /**
     * Test registering a non-wrapper class throws.
     *
     * @return void
     */
    public function testRegisterWrapperFailure(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(static::class);

        AdapterFactory::instance()->registerWrapper('bad', static::class);
    }

    /**
     * Test resolving an unknown wrapper throws.
     *
     * @return void
     */
    public function testGetWrapperFailure(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Wrapper "nope" has not been registered');

        AdapterFactory::instance()->getWrapper('nope', new FakeAdapter());
    }
}
