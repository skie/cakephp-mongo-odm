<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Driver;

use Cake\Core\Exception\CakeException;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Enum\DriverFeature;
use Crustum\Mongo\Database\Log\CommandSubscriber;
use Crustum\Mongo\Database\Log\QueryLogger;
use Crustum\Mongo\Test\TestCase\Database\Log\MemoryLogger;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Driver\Manager;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * Tests the MongoDriver class.
 *
 * Adapted from cake50/tests/TestCase/Database/DriverTest.php for the Mongo
 * connection-string/config/capability surface.
 */
#[CoversClass(MongoDriver::class)]
class MongoDriverTest extends TestCase
{
    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        CommandSubscriber::resetMonitor();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        CommandSubscriber::resetMonitor();
        parent::tearDown();
    }

    /**
     * Test the constructor throws for a missing database key.
     *
     * @return void
     */
    public function testConstructorException(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Mongo driver requires a "database" key.');

        new MongoDriver(['host' => '127.0.0.1']);
    }

    /**
     * Test the constructor accepts a valid config.
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);
        $this->assertSame(['database' => 'test_db', 'log' => false], $driver->config());
    }

    /**
     * Test the driver builds a DSN from host/port.
     *
     * @return void
     */
    public function testBuildDsnFromHostPort(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27018,
            'database' => 'test_db',
        ]);

        $dsn = $this->invokeBuildDsn($driver);
        $this->assertSame('mongodb://127.0.0.1:27018/test_db', $dsn);
    }

    /**
     * Test the driver builds a DSN with credentials.
     *
     * @return void
     */
    public function testBuildDsnWithCredentials(): void
    {
        $driver = new MongoDriver([
            'host' => 'localhost',
            'port' => 27017,
            'username' => 'user',
            'password' => 'pass@word',
            'database' => 'test_db',
        ]);

        $dsn = $this->invokeBuildDsn($driver);
        $this->assertSame('mongodb://user:pass%40word@localhost:27017/test_db', $dsn);
    }

    /**
     * Test the driver builds a DSN from a multi-host list with options
     * (Atlas replica set through ConnectionManager — see 53-cakecore-dsn-parser).
     *
     * @return void
     */
    public function testBuildDsnFromHostsWithOptions(): void
    {
        $driver = new MongoDriver([
            'username' => 'u',
            'password' => 'p',
            'hosts' => ['h1:27017', 'h2:27017'],
            'database' => 'mydb',
            'options' => ['ssl' => 'true', 'replicaSet' => 'rs0', 'authSource' => 'admin'],
        ]);

        $dsn = $this->invokeBuildDsn($driver);
        $this->assertSame(
            'mongodb://u:p@h1:27017,h2:27017/mydb?ssl=true&replicaSet=rs0&authSource=admin',
            $dsn,
        );
    }

    /**
     * Test the driver uses an explicit url when given.
     *
     * @return void
     */
    public function testBuildDsnWithUrl(): void
    {
        $driver = new MongoDriver([
            'url' => 'mongodb://custom:27017',
            'host' => 'ignored',
            'database' => 'test_db',
        ]);

        $dsn = $this->invokeBuildDsn($driver);
        $this->assertSame('mongodb://custom:27017', $dsn);
    }

    /**
     * Test supports() reports the documented capabilities.
     *
     * @return void
     */
    public function testSupports(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);

        $this->assertTrue($driver->supports(DriverFeature::Aggregation));
        $this->assertTrue($driver->supports(DriverFeature::Sessions));
        $this->assertTrue($driver->supports(DriverFeature::Transactions));
        $this->assertTrue($driver->supports(DriverFeature::ChangeStreams));
        $this->assertFalse($driver->supports(DriverFeature::SearchIndex));
        $this->assertFalse($driver->supports(DriverFeature::VectorSearch));
    }

    /**
     * Test connect() creates a client and getDatabase() selects it.
     *
     * @return void
     */
    public function testConnectAndGetDatabase(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);

        $this->assertInstanceOf(Client::class, $driver->getClient());
        $this->assertInstanceOf(Database::class, $driver->getDatabase());
        $this->assertInstanceOf(Manager::class, $driver->getManager());
    }

    /**
     * Test getCollection returns a Mongo collection.
     *
     * @return void
     */
    public function testGetCollection(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);

        $this->assertInstanceOf(Collection::class, $driver->getCollection('articles'));
    }

    /**
     * Test disconnect resets client and database.
     *
     * @return void
     */
    public function testDisconnect(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);

        $driver->getClient();
        $driver->disconnect();

        $reflection = new ReflectionProperty(MongoDriver::class, 'client');
        $this->assertNull($reflection->getValue($driver));
    }

    /**
     * Test isConnected reports the client state.
     *
     * @return void
     */
    public function testIsConnected(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);

        $this->assertFalse($driver->isConnected());

        $driver->getClient();
        $this->assertTrue($driver->isConnected());

        $driver->disconnect();
        $this->assertFalse($driver->isConnected());
    }

    /**
     * Test the destructor disconnects the driver.
     *
     * @return void
     */
    public function testDestructor(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);

        $driver->getClient();
        $this->assertTrue($driver->isConnected());

        $driver->__destruct();
        $this->assertFalse($driver->isConnected());
    }

    /**
     * Test the logger is null by default and a QueryLogger when `log => true`.
     *
     * @return void
     */
    public function testGetLoggerDefault(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);
        $this->assertNull($driver->getLogger());
        $this->assertFalse($driver->isQueryLoggingEnabled());

        $driver = new MongoDriver(['database' => 'test_db', 'log' => true]);
        $this->assertInstanceOf(QueryLogger::class, $driver->getLogger());
        $this->assertSame(QueryLogger::SCOPES, $driver->getLogger()->scopes());
        $this->assertTrue($driver->isQueryLoggingEnabled());
    }

    /**
     * Test setLogger replaces the logger and enables query logging.
     *
     * @return void
     */
    public function testSetLogger(): void
    {
        $logger = new QueryLogger(['connection' => 'test']);
        $driver = new MongoDriver(['database' => 'test_db']);
        $driver->setLogger($logger);

        $this->assertSame($logger, $driver->getLogger());
        $this->assertTrue($driver->isQueryLoggingEnabled());
    }

    /**
     * Test the log config accepts a PSR-3 logger instance.
     *
     * @return void
     */
    public function testLogConfigAcceptsLoggerInstance(): void
    {
        $logger = new MemoryLogger();
        $driver = new MongoDriver(['database' => 'test_db', 'log' => $logger]);

        $this->assertSame($logger, $driver->getLogger());
        $this->assertTrue($driver->isQueryLoggingEnabled());
    }

    /**
     * Test `log => true` registers the CommandSubscriber (not only the flag).
     *
     * @return void
     */
    public function testLogConfigTrueRegistersSubscriber(): void
    {
        $inner = new MemoryLogger();
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
            'log' => $inner,
        ]);

        try {
            $this->assertTrue($driver->isQueryLoggingEnabled());

            $collection = $driver->getCollection('log_driver_config_test');
            $collection->deleteMany([]);
            $collection->insertOne(['title' => 'from config']);

            $commands = array_column(array_column($inner->records, 2), 'command');
            $this->assertNotEmpty($commands);
            $this->assertTrue(
                array_any($commands, static fn(array $command): bool => array_key_exists('insert', $command)),
            );
        } finally {
            $driver->disableQueryLogging();
        }
    }

    /**
     * Test enableQueryLogging registers the subscriber and captures a command.
     *
     * @return void
     */
    public function testEnableQueryLogging(): void
    {
        $inner = new MemoryLogger();
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);
        $driver->setLogger($inner);

        try {
            $this->assertTrue($driver->isQueryLoggingEnabled());

            $collection = $driver->getCollection('log_driver_test');
            $collection->deleteMany([]);
            $collection->insertOne(['title' => 'logged']);

            $commands = array_column(array_column($inner->records, 2), 'command');
            $this->assertNotEmpty($commands);
            $this->assertTrue(
                array_any($commands, static fn(array $command): bool => array_key_exists('insert', $command)),
            );
        } finally {
            $driver->disableQueryLogging();
        }
    }

    /**
     * Test enableQueryLogging can be called repeatedly without double-logging.
     *
     * @return void
     */
    public function testEnableQueryLoggingIsIdempotent(): void
    {
        $inner = new MemoryLogger();
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);
        $driver->setLogger($inner);
        $driver->enableQueryLogging();
        $driver->enableQueryLogging();

        try {
            $collection = $driver->getCollection('log_driver_idempotent_test');
            $collection->deleteMany([]);
            $before = count($inner->records);
            $collection->insertOne(['title' => 'once']);

            $inserts = [];
            foreach (array_slice($inner->records, $before) as $record) {
                $context = $record[2] ?? null;
                if (
                    is_array($context) && isset($context['command']) && is_array($context['command'])
                    && array_key_exists('insert', $context['command'])
                ) {
                    $inserts[] = $record;
                }
            }

            $this->assertCount(1, $inserts);
        } finally {
            $driver->disableQueryLogging();
        }
    }

    /**
     * Test disableQueryLogging unregisters the subscriber.
     *
     * @return void
     */
    public function testDisableQueryLogging(): void
    {
        $inner = new MemoryLogger();
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
        ]);
        $driver->setLogger($inner);
        $driver->disableQueryLogging();

        $collection = $driver->getCollection('log_driver_test');
        $collection->deleteMany([]);
        $collection->insertOne(['title' => 'not logged']);

        $this->assertFalse($driver->isQueryLoggingEnabled());
        $this->assertCount(0, $inner->records);
    }

    /**
     * Test log() returns false when logging is disabled.
     *
     * @return void
     */
    public function testLogDisabledReturnsFalse(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);
        $this->assertFalse($driver->log('noop'));
    }

    /**
     * Test log() forwards through the logger when logging is enabled.
     *
     * @return void
     */
    public function testLogEnabledReturnsTrue(): void
    {
        $logger = new MemoryLogger();
        $driver = new MongoDriver(['database' => 'test_db']);
        $driver->setLogger($logger);

        try {
            $this->assertTrue($driver->log('hello'));
            $this->assertCount(1, $logger->records);
        } finally {
            $driver->disableQueryLogging();
        }
    }

    /**
     * Test setLogger() replaces an already-registered subscriber logger.
     *
     * @return void
     */
    public function testSetLoggerReplacesActiveSubscriber(): void
    {
        $first = new MemoryLogger();
        $driver = new MongoDriver(['database' => 'test_db', 'log' => $first]);
        $this->assertTrue($driver->isQueryLoggingEnabled());

        $second = new MemoryLogger();
        $driver->setLogger($second);

        try {
            $this->assertSame($second, $driver->getLogger());
            $this->assertTrue($driver->isQueryLoggingEnabled());
        } finally {
            $driver->disableQueryLogging();
        }
    }

    /**
     * Test an unknown logger class name is rejected.
     *
     * @return void
     */
    public function testConstructorRejectsUnknownLoggerClass(): void
    {
        $this->expectException(CakeException::class);

        new MongoDriver(['database' => 'test_db', 'log' => 'MissingLoggerXyz']);
    }

    /**
     * Test non-array options are ignored.
     *
     * @return void
     */
    public function testGetOptionsNonArray(): void
    {
        $driver = new MongoDriver(['database' => 'test_db', 'options' => 'bogus']);

        $this->assertSame([], $driver->getOptions());
    }

    /**
     * Test the read role defaults to secondaryPreferred.
     *
     * @return void
     */
    public function testGetOptionsReadRoleDefaultsSecondaryPreferred(): void
    {
        $driver = new MongoDriver(['database' => 'test_db', '_role' => Connection::ROLE_READ]);

        $this->assertSame(['readPreference' => 'secondaryPreferred'], $driver->getOptions());
    }

    /**
     * Test the read role keeps an explicit read preference.
     *
     * @return void
     */
    public function testGetOptionsReadRoleKeepsExplicitPreference(): void
    {
        $driver = new MongoDriver([
            'database' => 'test_db',
            '_role' => Connection::ROLE_READ,
            'options' => ['readPreference' => 'primary'],
        ]);

        $this->assertSame(['readPreference' => 'primary'], $driver->getOptions());
    }

    /**
     * Test the write role sets no default read preference.
     *
     * @return void
     */
    public function testGetOptionsWriteRoleHasNoDefaultPreference(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);

        $this->assertSame([], $driver->getOptions());
    }

    /**
     * Test debug info for a disconnected driver.
     *
     * @return void
     */
    public function testDebugInfoDisconnected(): void
    {
        $driver = new MongoDriver(['database' => 'test_db']);
        $info = $driver->__debugInfo();

        $this->assertFalse($info['connected']);
        $this->assertNull($info['database']);
        $this->assertFalse($info['logQueries']);
    }

    /**
     * Test debug info for a connected driver.
     *
     * @return void
     */
    public function testDebugInfoConnected(): void
    {
        $driver = new MongoDriver([
            'host' => '127.0.0.1',
            'port' => 27017,
            'database' => 'test_mongo_db',
            'options' => ['serverSelectionTimeoutMS' => 2000],
        ]);

        try {
            $driver->getManager()->selectServer();
        } catch (Throwable $throwable) {
            $this->markTestSkipped('MongoDB unavailable: ' . $throwable->getMessage());
        }

        $driver->getDatabase();
        $info = $driver->__debugInfo();

        $this->assertTrue($info['connected']);
        $this->assertSame('test_mongo_db', $info['database']);

        $driver->disconnect();
    }

    /**
     * Test window support reports false when the server is unreachable.
     *
     * @return void
     */
    public function testSupportsWindowFunctionsFailureReturnsFalse(): void
    {
        $driver = new class (['database' => 'test_db']) extends MongoDriver {
            public function getManager(): Manager
            {
                throw new RuntimeException('no server');
            }
        };

        $this->assertFalse($driver->supports(DriverFeature::Window));
    }

    /**
     * Test window support against a live server.
     *
     * @return void
     */
    public function testSupportsWindowFunctionsLive(): void
    {
        // Host/port/database come from the test environment (CI overrides
        // TEST_MONGO_HOST/TEST_MONGO_PORT; TEST_MONGO_DATABASE carries the
        // ParaTest token) — never hardcode them, the live dial would fail.
        $driver = new MongoDriver([
            'host' => mongoTestEnv('TEST_MONGO_HOST', '127.0.0.1') ?? '127.0.0.1',
            'port' => (int)(mongoTestEnv('TEST_MONGO_PORT', '27017') ?? 27017),
            'database' => TEST_MONGO_DATABASE,
            'options' => ['serverSelectionTimeoutMS' => 2000],
        ]);

        try {
            $driver->getManager()->selectServer();
        } catch (Throwable $throwable) {
            $this->markTestSkipped('MongoDB unavailable: ' . $throwable->getMessage());
        }

        $this->assertTrue($driver->supports(DriverFeature::Window));

        $driver->disconnect();
    }

    /**
     * Invokes the protected buildDsn() method.
     *
     * @param \Crustum\Mongo\Database\Driver\MongoDriver $driver The driver.
     * @return string
     */
    protected function invokeBuildDsn(MongoDriver $driver): string
    {
        $method = new ReflectionMethod(MongoDriver::class, 'buildDsn');

        return $method->invoke($driver);
    }
}
