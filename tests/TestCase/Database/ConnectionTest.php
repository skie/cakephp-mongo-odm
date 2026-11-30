<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\Cache\Cache;
use Cake\Cache\Engine\FileEngine;
use Cake\Core\Exception\CakeException;
use Cake\Datasource\ConnectionInterface;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\DriverInterface;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Enum\DriverFeature;
use Crustum\Mongo\Database\Query\DeleteQuery;
use Crustum\Mongo\Database\Query\InsertQuery;
use Crustum\Mongo\Database\Query\Query;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Database\Query\UpdateQuery;
use Crustum\Mongo\Database\Schema\CachedSchemaCollection;
use Crustum\Mongo\Database\Schema\SchemaCollection;
use Crustum\Mongo\Datasource\SchemaCollectionInterface;
use Crustum\Mongo\Test\TestCase\Database\Log\MemoryLogger;
use DebugKit\Database\Log\DebugLog;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\DeleteResult;
use MongoDB\Driver\CursorInterface;
use MongoDB\Driver\Manager;
use MongoDB\Driver\Session;
use MongoDB\InsertManyResult;
use MongoDB\UpdateResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Stub;
use Psr\SimpleCache\CacheInterface;
use ReflectionProperty;
use RuntimeException;
use stdClass;
use Throwable;
use Traversable;

/**
 * Tests the Connection class.
 *
 * Adapted from cake50/tests/TestCase/Database/ConnectionTest.php for the Mongo
 * driver/run/schema-cache lifecycle.
 *
 * @rewritten-from \Cake\Test\TestCase\Database\ConnectionTest
 */
#[CoversClass(Connection::class)]
class ConnectionTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    /**
     * Test getLogger / setLogger delegate to the write driver (DebugKit path).
     *
     * @return void
     */
    public function testGetSetLoggerDelegateToDriver(): void
    {
        $connection = new Connection([
            'name' => 'logger_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'log' => false,
        ]);

        $this->assertNull($connection->getLogger());

        $inner = new MemoryLogger();
        $connection->setLogger($inner);

        $this->assertSame($inner, $connection->getLogger());
        $this->assertSame($inner, $connection->getDriver()->getLogger());
        $this->assertTrue($connection->getDriver()->isQueryLoggingEnabled());
    }

    /**
     * Test DebugKit-style wrap keeps the previous logger as DebugLog inner.
     *
     * SqlLogPanel uses Connection::getLogger() for non-Cake drivers; without it
     * the panel would call setLogger(DebugLog(null)) and drop Speculum.
     *
     * @return void
     */
    public function testDebugKitStyleWrapPreservesExistingLogger(): void
    {
        $connection = new Connection([
            'name' => 'debugkit_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'log' => true,
        ]);

        $existing = $connection->getLogger();
        $this->assertNotNull($existing);

        if (!class_exists(DebugLog::class)) {
            $this->markTestSkipped('DebugKit is not installed.');
        }

        $debugLog = new DebugLog($existing, 'debugkit_conn', false);
        $connection->getDriver()->setLogger($debugLog);

        $this->assertInstanceOf(DebugLog::class, $connection->getLogger());
        $ref = new ReflectionProperty($debugLog, '_logger');
        $this->assertSame($existing, $ref->getValue($debugLog));
    }

    /**
     * Test the constructor wires the driver.
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $connection = new Connection([
            'name' => 'my_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);

        $this->assertSame('my_conn', $connection->configName());
        $this->assertInstanceOf(MongoDriver::class, $connection->getDriver());
    }

    /**
     * Test the constructor throws for a missing database key.
     *
     * @return void
     */
    public function testConstructorMissingDatabase(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Mongo driver requires a "database" key.');

        new Connection(['name' => 'broken']);
    }

    /**
     * Test that a flat config reuses one driver for both roles.
     *
     * @return void
     */
    public function testFlatConfigReusesSingleDriver(): void
    {
        $connection = new Connection([
            'name' => 'flat',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);

        $this->assertSame($connection->getReadDriver(), $connection->getWriteDriver());
        $this->assertSame($connection->getDriver(), $connection->getWriteDriver());
        $this->assertSame($connection->getDriver(Connection::ROLE_WRITE), $connection->getWriteDriver());
        $this->assertSame($connection->getDriver(Connection::ROLE_READ), $connection->getReadDriver());
    }

    /**
     * Test that a read/write split config builds two distinct role drivers.
     *
     * @return void
     */
    public function testReadWriteSplitBuildsTwoDrivers(): void
    {
        $connection = new Connection([
            'name' => 'split',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'write' => ['username' => 'writer'],
            'read' => ['username' => 'reader'],
        ]);

        $this->assertNotSame($connection->getReadDriver(), $connection->getWriteDriver());
        $this->assertSame(Connection::ROLE_WRITE, $connection->getWriteDriver()->getRole());
        $this->assertSame(Connection::ROLE_READ, $connection->getReadDriver()->getRole());
        $this->assertSame('writer', $connection->getWriteDriver()->config()['username']);
        $this->assertSame('reader', $connection->getReadDriver()->config()['username']);
    }

    /**
     * Test that the read-role driver emits secondaryPreferred readPreference.
     *
     * @return void
     */
    public function testReadDriverEmitsSecondaryPreferred(): void
    {
        $connection = new Connection([
            'name' => 'role_read',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'read' => ['username' => 'reader'],
        ]);

        $writeOptions = $connection->getWriteDriver()->getOptions();
        $this->assertArrayNotHasKey('readPreference', $writeOptions);

        $readOptions = $connection->getReadDriver()->getOptions();
        $this->assertSame('secondaryPreferred', $readOptions['readPreference']);
    }

    /**
     * Test that a query's connection role routes through the matching driver.
     *
     * @return void
     */
    public function testQueryConnectionRoleSelectsDriver(): void
    {
        $connection = new Connection([
            'name' => 'role_query',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'read' => ['username' => 'reader'],
        ]);

        $query = $connection->selectQuery()->from('items');
        $this->assertSame(Connection::ROLE_WRITE, $query->getConnectionRole());

        $query->useReadRole();
        $this->assertSame(Connection::ROLE_READ, $query->getConnectionRole());
        $this->assertSame($connection->getReadDriver(), $connection->getDriver($query->getConnectionRole()));

        $query->useWriteRole();
        $this->assertSame(Connection::ROLE_WRITE, $query->getConnectionRole());
        $this->assertSame($connection->getWriteDriver(), $connection->getDriver($query->getConnectionRole()));
    }

    /**
     * Test that a read sub-config's options fully replace the shared options
     * (cake6 behaviour: the role sub-config wins on the top level, so TLS must
     * be declared per role when a role sets its own options).
     *
     * @return void
     */
    public function testReadWriteSplitOptionsOverrideShared(): void
    {
        $connection = new Connection([
            'name' => 'split_options',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'options' => [
                'tls' => 'true',
                'tlsCAFile' => '/path/to/bundle.pem',
                'retryWrites' => false,
            ],
            'read' => [
                'options' => ['readPreference' => 'secondaryPreferred'],
            ],
            'write' => [
                'options' => ['readPreference' => 'primary'],
            ],
        ]);

        $readOptions = $connection->getReadDriver()->getOptions();
        $this->assertSame(['readPreference' => 'secondaryPreferred'], $readOptions);

        $writeOptions = $connection->getWriteDriver()->getOptions();
        $this->assertSame(['readPreference' => 'primary'], $writeOptions);
    }

    /**
     * Test the connection implements ConnectionInterface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(ConnectionInterface::class, $this->connection);
    }

    /**
     * Test configName and config.
     *
     * @return void
     */
    public function testConfig(): void
    {
        $this->assertSame('test_mongo', $this->connection->configName());
        $config = $this->connection->config();
        $this->assertSame(TEST_MONGO_DATABASE, $config['database']);
    }

    /**
     * Test getClient / getDatabase / getCollection accessors.
     *
     * @return void
     */
    public function testAccessors(): void
    {
        $this->assertInstanceOf(Client::class, $this->connection->getClient());
        $this->assertInstanceOf(Database::class, $this->connection->getDatabase());
        $this->assertInstanceOf(Collection::class, $this->connection->getCollection('articles'));
    }

    /**
     * Test getSchemaCollection returns a SchemaCollection by default.
     *
     * @return void
     */
    public function testGetSchemaCollection(): void
    {
        $schema = $this->connection->getSchemaCollection();
        $this->assertInstanceOf(SchemaCollectionInterface::class, $schema);
        $this->assertSame($schema, $this->connection->getSchemaCollection());
    }

    /**
     * Test cacheMetadata(false) keeps a plain SchemaCollection.
     *
     * @return void
     */
    public function testCacheMetadataDisabled(): void
    {
        $this->connection->cacheMetadata(false);
        $schema = $this->connection->getSchemaCollection();
        $this->assertInstanceOf(SchemaCollection::class, $schema);
        $this->assertNotInstanceOf(CachedSchemaCollection::class, $schema);
    }

    /**
     * Test cacheMetadata() wraps the collection in the cached decorator.
     *
     * @return void
     */
    public function testCacheMetadataEnabled(): void
    {
        if (!Cache::getConfig('_mongo_test_cache')) {
            Cache::setConfig('_mongo_test_cache', [
                'className' => FileEngine::class,
                'path' => TMP . 'cache/models/',
                'prefix' => 'mongo_test_cache_',
            ]);
        }

        $this->connection->cacheMetadata('_mongo_test_cache');
        $schema = $this->connection->getSchemaCollection();
        $this->assertInstanceOf(CachedSchemaCollection::class, $schema);
    }

    /**
     * Test setSchemaCollection replaces the instance.
     *
     * @return void
     */
    public function testSetSchemaCollection(): void
    {
        $this->connection->cacheMetadata(false);
        $schema = new SchemaCollection($this->connection);
        $this->assertSame($this->connection, $this->connection->setSchemaCollection($schema));
        $this->assertSame($schema, $this->connection->getSchemaCollection());
    }

    /**
     * Test run() dispatches a find query.
     *
     * @return void
     */
    public function testRunFind(): void
    {
        $collection = $this->connection->getCollection('connection_test');
        $collection->deleteMany([]);
        $collection->insertOne(['title' => 'One']);

        $query = new SelectQuery($this->connection, 'connection_test');
        $result = $this->connection->run($query);

        $this->assertInstanceOf(Traversable::class, $result);
        $this->assertCount(1, iterator_to_array($result, false));
        $collection->deleteMany([]);
    }

    /**
     * Test run() dispatches an insert query.
     *
     * @return void
     */
    public function testRunInsert(): void
    {
        $collection = $this->connection->getCollection('connection_test');
        $collection->deleteMany([]);

        $query = new InsertQuery($this->connection, 'connection_test');
        $query->values(['title' => 'One']);

        $ids = $this->connection->run($query);
        $this->assertIsArray($ids);
        $this->assertCount(1, $ids);
        $collection->deleteMany([]);
    }

    /**
     * Test setCacher/getCacher.
     *
     * @return void
     */
    public function testCacher(): void
    {
        $this->connection->setCacher(Cache::pool('_cake_model_'));
        $this->assertInstanceOf(CacheInterface::class, $this->connection->getCacher());
    }

    /**
     * Test getCacher lazily builds a pool from cacheMetadata config.
     *
     * @return void
     */
    public function testGetCacherLazy(): void
    {
        if (!Cache::getConfig('_mongo_test_cache')) {
            Cache::setConfig('_mongo_test_cache', [
                'className' => FileEngine::class,
                'path' => TMP . 'cache/models/',
                'prefix' => 'mongo_test_cache_',
            ]);
        }

        $connection = new Connection([
            'name' => 'cacher_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => TEST_MONGO_DATABASE,
            'cacheMetadata' => '_mongo_test_cache',
        ]);

        $this->assertInstanceOf(CacheInterface::class, $connection->getCacher());
    }

    /**
     * Test the log config wires a PSR-3 logger onto the driver.
     *
     * Query logging lives on the driver (matching `Cake\Database\Driver`); the
     * connection only forwards the `log` config when constructing the driver.
     *
     * @return void
     */
    public function testLogConfigWiresDriverLogger(): void
    {
        $logger = new MemoryLogger();
        $connection = new Connection([
            'name' => 'logger_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => TEST_MONGO_DATABASE,
            'log' => $logger,
        ]);

        $driver = $connection->getDriver();
        $this->assertInstanceOf(MongoDriver::class, $driver);
        $this->assertSame($logger, $driver->getLogger());
        $this->assertTrue($driver->isQueryLoggingEnabled());
    }

    /**
     * Skip when the server cannot run real multi-document transactions.
     *
     * @return void
     */
    protected function requireReplicaSet(): void
    {
        if (!$this->connection->supportsTransactions()) {
            $this->markTestSkipped('Server does not support transactions (needs a replica set or mongos).');
        }
    }

    /**
     * Test begin/commit round-trips writes.
     *
     * @return void
     */
    public function testSimpleTransactions(): void
    {
        $this->requireReplicaSet();

        $collection = $this->connection->getCollection('tx_test');
        $collection->deleteMany([]);

        $this->assertFalse($this->connection->inTransaction());
        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());
        $this->assertInstanceOf(Session::class, $this->connection->getSession());

        $query = new InsertQuery($this->connection, 'tx_test');
        $query->values(['title' => 'One']);

        $this->connection->run($query);

        $this->assertTrue($this->connection->commit());

        $this->assertFalse($this->connection->inTransaction());
        $this->assertNull($this->connection->getSession());
        $this->assertSame(1, $collection->countDocuments());
        $collection->deleteMany([]);
    }

    /**
     * Test rollback discards writes.
     *
     * @return void
     */
    public function testRollback(): void
    {
        $this->requireReplicaSet();

        $collection = $this->connection->getCollection('tx_test');
        $collection->deleteMany([]);

        $this->connection->begin();

        $query = new InsertQuery($this->connection, 'tx_test');
        $query->values(['title' => 'One']);

        $this->connection->run($query);

        $this->assertTrue($this->connection->rollback());

        $this->assertFalse($this->connection->inTransaction());
        $this->assertSame(0, $collection->countDocuments());
        $collection->deleteMany([]);
    }

    /**
     * Test commit without a transaction returns false.
     *
     * @return void
     */
    public function testCommitWithoutTransaction(): void
    {
        $this->assertFalse($this->connection->commit());
        $this->assertFalse($this->connection->rollback());
    }

    /**
     * Test nested begin/commit emulates savepoints.
     *
     * @return void
     */
    public function testNestedTransaction(): void
    {
        $this->connection->begin();
        $this->connection->begin();
        $this->assertTrue($this->connection->inTransaction());

        $this->assertTrue($this->connection->commit());
        $this->assertTrue($this->connection->inTransaction());

        $this->assertTrue($this->connection->commit());
        $this->assertFalse($this->connection->inTransaction());
    }

    /**
     * Test transactional() commits on success.
     *
     * @return void
     */
    public function testTransactionalSuccess(): void
    {
        $this->requireReplicaSet();

        $collection = $this->connection->getCollection('tx_test');
        $collection->deleteMany([]);

        $result = $this->connection->transactional(function (Connection $connection) {
            $query = new InsertQuery($connection, 'tx_test');
            $query->values(['title' => 'One']);

            return $connection->run($query);
        });

        $this->assertIsArray($result);
        $this->assertSame(1, $collection->countDocuments());
        $collection->deleteMany([]);
    }

    /**
     * Test transactional() returns false without committing on false result.
     *
     * @return void
     */
    public function testTransactionalFalseResult(): void
    {
        $collection = $this->connection->getCollection('tx_test');
        $collection->deleteMany([]);

        $result = $this->connection->transactional(fn(): false => false);

        $this->assertFalse($result);
        $this->assertSame(0, $collection->countDocuments());
        $collection->deleteMany([]);
    }

    /**
     * Test transactional() rolls back and rethrows on exception.
     *
     * @return void
     */
    public function testTransactionalWithException(): void
    {
        $this->requireReplicaSet();

        $collection = $this->connection->getCollection('tx_test');
        $collection->deleteMany([]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');

        try {
            $this->connection->transactional(function (Connection $connection): void {
                $query = new InsertQuery($connection, 'tx_test');
                $query->values(['title' => 'One']);

                $connection->run($query);

                throw new RuntimeException('boom');
            });
        } finally {
            $this->assertFalse($this->connection->inTransaction());
            $this->assertSame(0, $collection->countDocuments());
            $collection->deleteMany([]);
        }
    }

    /**
     * Test afterCommit() runs immediately outside a transaction.
     *
     * @return void
     */
    public function testAfterCommitExecutesImmediatelyOutsideTransaction(): void
    {
        $executed = [];
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'called';
        });

        $this->assertSame(['called'], $executed);
    }

    /**
     * Test afterCommit() fires on outer commit.
     *
     * @return void
     */
    public function testAfterCommitFiresOnCommit(): void
    {
        $executed = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'called';
        });

        $this->assertSame([], $executed);
        $this->assertTrue($this->connection->commit());

        $this->assertSame(['called'], $executed);
    }

    /**
     * Test afterCommit() callbacks are discarded on rollback.
     *
     * @return void
     */
    public function testAfterCommitDiscardedOnRollback(): void
    {
        $executed = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'called';
        });

        $this->assertTrue($this->connection->rollback());
        $this->assertSame([], $executed);
    }

    /**
     * Test afterCommit() callbacks fire in registration order.
     *
     * @return void
     */
    public function testAfterCommitCallbacksFireInRegistrationOrder(): void
    {
        $executed = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'first';
        });
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'second';
        });

        $this->connection->commit();

        $this->assertSame(['first', 'second'], $executed);
    }

    /**
     * Test afterCommit() callbacks fire once for nested transactions.
     *
     * @return void
     */
    public function testAfterCommitFiresOnceForNestedTransactions(): void
    {
        $executed = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'called';
        });

        $this->connection->begin();
        $this->connection->commit();
        $this->assertSame([], $executed);

        $this->connection->commit();
        $this->assertSame(['called'], $executed);
    }

    /**
     * Test a callback that throws stops the remaining callbacks.
     *
     * @return void
     */
    public function testAfterCommitCallbackExceptionStopsExecution(): void
    {
        $executed = [];
        $this->connection->begin();
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'first';
        });
        $this->connection->afterCommit(function (): void {
            throw new RuntimeException('boom');
        });
        $this->connection->afterCommit(function () use (&$executed): void {
            $executed[] = 'third';
        });

        $this->expectException(RuntimeException::class);
        $this->connection->commit();
    }

    /**
     * Test insertQuery/updateQuery/deleteQuery factories delegate to the query factory.
     *
     * @return void
     */
    public function testInsertUpdateDeleteQueryFactories(): void
    {
        $connection = new Connection([
            'name' => 'factories_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);

        $insert = $connection->insertQuery('items', ['title' => 'One']);
        $this->assertInstanceOf(InsertQuery::class, $insert);
        $this->assertSame('items', $insert->getCollection());

        $update = $connection->updateQuery('items', ['title' => 'Two'], ['title' => 'One']);
        $this->assertInstanceOf(UpdateQuery::class, $update);
        $this->assertSame('items', $update->getCollection());

        $delete = $connection->deleteQuery('items', ['title' => 'One']);
        $this->assertInstanceOf(DeleteQuery::class, $delete);
        $this->assertSame('items', $delete->getCollection());

        $this->assertNull($connection->getSession());
    }

    /**
     * Test a driver instance is reused for both roles.
     *
     * @return void
     */
    public function testCreateDriversWithDriverInstance(): void
    {
        $driver = $this->createStub(MongoDriver::class);
        $connection = new Connection(['name' => 'instance_conn', 'driver' => $driver]);

        $this->assertSame($driver, $connection->getReadDriver());
        $this->assertSame($driver, $connection->getWriteDriver());
    }

    /**
     * Test an invalid driver class name throws.
     *
     * @return void
     */
    public function testCreateDriversInvalidStringThrows(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('must implement');

        new Connection(['name' => 'bad_driver', 'driver' => stdClass::class]);
    }

    /**
     * Test a non-string non-driver object throws.
     *
     * @return void
     */
    public function testCreateDriversInvalidObjectThrows(): void
    {
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('must implement');

        new Connection(['name' => 'bad_object', 'driver' => new stdClass()]);
    }

    /**
     * Test getSession returns null when no transaction is active.
     *
     * @return void
     */
    public function testGetSessionInitiallyNull(): void
    {
        $connection = new Connection([
            'name' => 'session_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);

        $this->assertNull($connection->getSession());
    }

    /**
     * Test __debugInfo masks secrets in flat and role configs.
     *
     * @return void
     */
    public function testDebugInfoMasksSecrets(): void
    {
        $connection = new Connection([
            'name' => 'debug_conn',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
            'username' => 'user',
            'password' => 'secret',
            'port' => 27017,
            'read' => ['username' => 'reader', 'password' => 'r-secret', 'host' => 'r-host'],
            'write' => ['username' => 'writer', 'password' => 'w-secret', 'database' => 'w-db'],
        ]);

        $info = $connection->__debugInfo();

        $this->assertSame('debug_conn', $info['name']);
        $this->assertSame('*****', $info['config']['password']);
        $this->assertSame('*****', $info['config']['username']);
        $this->assertSame('*****', $info['config']['host']);
        $this->assertSame('*****', $info['config']['database']);
        $this->assertSame('*****', $info['config']['port']);
        $this->assertSame('*****', $info['config']['read']['password']);
        $this->assertSame('*****', $info['config']['read']['username']);
        $this->assertSame('*****', $info['config']['read']['host']);
        $this->assertSame('*****', $info['config']['write']['password']);
        $this->assertSame('*****', $info['config']['write']['username']);
        $this->assertSame('*****', $info['config']['write']['database']);
        $this->assertArrayHasKey('driver', $info);
        $this->assertFalse($info['inTransaction']);
    }

    /**
     * Test getLogger returns null when the driver has no getLogger method.
     *
     * @return void
     */
    public function testGetLoggerReturnsNullWhenDriverLacksMethod(): void
    {
        $driver = new class implements DriverInterface {
            public function getClient(): Client
            {
                throw new RuntimeException('No client in bare driver.');
            }

            public function getDatabase(): Database
            {
                throw new RuntimeException('No database in bare driver.');
            }

            public function getManager(): Manager
            {
                throw new RuntimeException('No manager in bare driver.');
            }

            public function getCollection(string $name): Collection
            {
                throw new RuntimeException('No collection in bare driver.');
            }

            public function supports(DriverFeature $feature): bool
            {
                return false;
            }

            public function config(): array
            {
                return [];
            }

            public function getRole(): string
            {
                return Connection::ROLE_WRITE;
            }

            public function connect(): void
            {
            }

            public function disconnect(): void
            {
            }
        };
        $connection = new Connection(['name' => 'bare_conn', 'driver' => $driver]);

        $this->assertNull($connection->getLogger());
    }

    /**
     * Test getLogger returns null when the driver logger is not PSR-3.
     *
     * @return void
     */
    public function testGetLoggerReturnsNullForNonLogger(): void
    {
        $driver = new class implements DriverInterface {
            public function getClient(): Client
            {
                throw new RuntimeException('No client in non-logger driver.');
            }

            public function getDatabase(): Database
            {
                throw new RuntimeException('No database in non-logger driver.');
            }

            public function getManager(): Manager
            {
                throw new RuntimeException('No manager in non-logger driver.');
            }

            public function getCollection(string $name): Collection
            {
                throw new RuntimeException('No collection in non-logger driver.');
            }

            public function supports(DriverFeature $feature): bool
            {
                return false;
            }

            public function config(): array
            {
                return [];
            }

            public function getRole(): string
            {
                return Connection::ROLE_WRITE;
            }

            public function connect(): void
            {
            }

            public function disconnect(): void
            {
            }

            /**
             * Returns a non-PSR-3 logger value.
             *
             * @return string
             */
            public function getLogger(): string
            {
                return 'not-a-logger';
            }
        };
        $connection = new Connection(['name' => 'nonlogger_conn', 'driver' => $driver]);

        $this->assertNull($connection->getLogger());
    }

    /**
     * Test getCacher falls back when cacheMetadata is not a string.
     *
     * @return void
     */
    public function testGetCacherHandlesNonStringCacheMetadata(): void
    {
        $connection = new Connection([
            'name' => 'cacher_nonstr',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => TEST_MONGO_DATABASE,
            'cacheMetadata' => 123,
        ]);

        $this->assertInstanceOf(CacheInterface::class, $connection->getCacher());
    }

    /**
     * Test run() dispatches an aggregate pipeline via a fake collection.
     *
     * @return void
     */
    public function testRunAggregate(): void
    {
        $cursor = $this->createStub(CursorInterface::class);
        $collection = $this->createStub(Collection::class);
        $collection->method('aggregate')->willReturn($cursor);

        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_agg', 'driver' => $driver]);

        $query = $this->createStub(SelectQuery::class);
        $query->method('compile')->willReturn([
            'type' => 'aggregate',
            'collection' => 'items',
            'pipeline' => [],
            'options' => [],
        ]);
        $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

        $this->assertSame($cursor, $connection->run($query));
    }

    /**
     * Test run() dispatches an update and sums modified plus upserted.
     *
     * @return void
     */
    public function testRunUpdate(): void
    {
        $result = $this->createStub(UpdateResult::class);
        $result->method('getModifiedCount')->willReturn(2);
        $result->method('getUpsertedCount')->willReturn(1);

        $collection = $this->createStub(Collection::class);
        $collection->method('updateMany')->willReturn($result);

        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_update', 'driver' => $driver]);

        $query = $this->createStub(UpdateQuery::class);
        $query->method('compile')->willReturn([
            'type' => Query::TYPE_UPDATE,
            'collection' => 'items',
            'filter' => ['title' => 'One'],
            'update' => ['$set' => ['title' => 'Two']],
            'options' => [],
        ]);
        $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

        $this->assertSame(3, $connection->run($query));
    }

    /**
     * Test run() dispatches a delete and returns the deleted count.
     *
     * @return void
     */
    public function testRunDelete(): void
    {
        $result = $this->createStub(DeleteResult::class);
        $result->method('getDeletedCount')->willReturn(4);

        $collection = $this->createStub(Collection::class);
        $collection->method('deleteMany')->willReturn($result);

        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_delete', 'driver' => $driver]);

        $query = $this->createStub(DeleteQuery::class);
        $query->method('compile')->willReturn([
            'type' => Query::TYPE_DELETE,
            'collection' => 'items',
            'filter' => ['title' => 'One'],
            'options' => [],
        ]);
        $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

        $this->assertSame(4, $connection->run($query));
    }

    /**
     * Test run() inserts many documents via a fake collection.
     *
     * @return void
     */
    public function testRunInsertMany(): void
    {
        $result = $this->createStub(InsertManyResult::class);
        $result->method('getInsertedIds')->willReturn([0 => 'a', 1 => 'b']);

        $collection = $this->createStub(Collection::class);
        $collection->method('insertMany')->willReturn($result);

        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_insert_many', 'driver' => $driver]);

        $query = $this->createStub(InsertQuery::class);
        $query->method('compile')->willReturn([
            'type' => Query::TYPE_INSERT,
            'collection' => 'items',
            'documents' => [['title' => 'One'], ['title' => 'Two']],
            'options' => [],
        ]);
        $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

        $this->assertSame(['a', 'b'], $connection->run($query));
    }

    /**
     * Test run() throws for an unsupported query type.
     *
     * @return void
     */
    public function testRunUnsupportedTypeThrows(): void
    {
        $collection = $this->createStub(Collection::class);
        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_bogus', 'driver' => $driver]);

        $query = $this->createStub(SelectQuery::class);
        $query->method('compile')->willReturn([
            'type' => 'bogus',
            'collection' => 'items',
            'options' => [],
        ]);
        $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Unsupported query type');
        $connection->run($query);
    }

    /**
     * Test supportsTransactions() caches the probe result.
     *
     * The first probe catches the connection failure and returns false;
     * the second call returns the cached value without probing.
     *
     * @return void
     */
    public function testSupportsTransactionsCachesResult(): void
    {
        $connection = new Connection([
            'name' => 'supports_cache',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'port' => 27099,
            'database' => 'test_db',
            'serverSelectionTimeoutMS' => 200,
        ]);

        $this->assertFalse($connection->supportsTransactions());
        $this->assertFalse($connection->supportsTransactions());
    }

    /**
     * Test supportsTransactions() true path with a live session and stubbed ping.
     *
     * Skips cleanly when no MongoDB server is reachable.
     *
     * @return void
     */
    public function testSupportsTransactionsTruePath(): void
    {
        try {
            $client = $this->connection->getClient();
            $client->listDatabases();
        } catch (Throwable) {
            $this->markTestSkipped('MongoDB server is not reachable.');
        }

        $database = $this->createStub(Database::class);
        $database->method('command')->willReturn($this->createStub(CursorInterface::class));

        $connection = $this->getMockBuilder(Connection::class)
            ->setConstructorArgs([['name' => 'supports_true', 'driver' => MongoDriver::class] + $this->connection->config()])
            ->onlyMethods(['getDatabase'])
            ->getMock();
        $connection->expects($this->once())->method('getDatabase')->willReturn($database);

        $this->assertTrue($connection->supportsTransactions());
    }

    /**
     * Test begin() creates a live session when transactions are supported.
     *
     * Skips cleanly when no MongoDB server is reachable.
     *
     * @return void
     */
    public function testBeginWithLiveSession(): void
    {
        try {
            $this->connection->getClient()->listDatabases();
        } catch (Throwable) {
            $this->markTestSkipped('MongoDB server is not reachable.');
        }

        $connection = new Connection($this->connection->config());
        $ref = new ReflectionProperty(Connection::class, 'transactionsSupported');
        $ref->setValue($connection, true);

        try {
            $connection->begin();

            $this->assertTrue($connection->inTransaction());
            $this->assertInstanceOf(Session::class, $connection->getSession());
            $this->assertTrue($connection->commit());
            $this->assertNull($connection->getSession());
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollback();
            }
        }
    }

    /**
     * Test begin() on an emulated transaction keeps the session null.
     *
     * @return void
     */
    public function testBeginEmulatedKeepsSessionNull(): void
    {
        $connection = new Connection([
            'name' => 'begin_emulated',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);
        $ref = new ReflectionProperty(Connection::class, 'transactionsSupported');
        $ref->setValue($connection, false);

        $connection->begin();

        $this->assertTrue($connection->inTransaction());
        $this->assertNull($connection->getSession());

        $this->assertTrue($connection->commit());
        $this->assertFalse($connection->inTransaction());
    }

    /**
     * Test commit() runs the session commit when a live session is active.
     *
     * Skips cleanly when no MongoDB server is reachable.
     *
     * @return void
     */
    public function testCommitWithLiveSession(): void
    {
        try {
            $this->connection->getClient()->listDatabases();
        } catch (Throwable) {
            $this->markTestSkipped('MongoDB server is not reachable.');
        }

        $connection = new Connection($this->connection->config());
        $ref = new ReflectionProperty(Connection::class, 'transactionsSupported');
        $ref->setValue($connection, true);

        try {
            $connection->begin();
            $this->assertInstanceOf(Session::class, $connection->getSession());
            $this->assertTrue($connection->commit());
            $this->assertNull($connection->getSession());
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollback();
            }
        }
    }

    /**
     * Test rollback() aborts a live session transaction.
     *
     * Skips cleanly when no MongoDB server is reachable.
     *
     * @return void
     */
    public function testRollbackWithLiveSession(): void
    {
        try {
            $this->connection->getClient()->listDatabases();
        } catch (Throwable) {
            $this->markTestSkipped('MongoDB server is not reachable.');
        }

        $connection = new Connection($this->connection->config());
        $ref = new ReflectionProperty(Connection::class, 'transactionsSupported');
        $ref->setValue($connection, true);

        try {
            $connection->begin();
            $this->assertInstanceOf(Session::class, $connection->getSession());
            $this->assertTrue($connection->rollback());
            $this->assertNull($connection->getSession());
            $this->assertFalse($connection->inTransaction());
        } finally {
            if ($connection->inTransaction()) {
                $connection->rollback();
            }
        }
    }

    /**
     * Test nested rollback only decrements the level.
     *
     * @return void
     */
    public function testNestedRollback(): void
    {
        $connection = new Connection([
            'name' => 'nested_rb',
            'driver' => MongoDriver::class,
            'host' => '127.0.0.1',
            'database' => 'test_db',
        ]);
        $ref = new ReflectionProperty(Connection::class, 'transactionsSupported');
        $ref->setValue($connection, false);

        $connection->begin();
        $connection->begin();
        $this->assertTrue($connection->inTransaction());

        $this->assertTrue($connection->rollback());
        $this->assertTrue($connection->inTransaction());

        $this->assertTrue($connection->rollback());
        $this->assertFalse($connection->inTransaction());
    }

    /**
     * Test run() forwards the active session in options when a session is set.
     *
     * Uses a live client session (startSession works on standalone) injected
     * into a fake-driver connection, so no replica set is required. Skips
     * cleanly when no MongoDB server is reachable.
     *
     * @return void
     */
    public function testRunForwardsSessionInOptions(): void
    {
        try {
            $liveSession = $this->connection->getClient()->startSession();
        } catch (Throwable) {
            $this->markTestSkipped('MongoDB server is not reachable.');
        }

        $seenOptions = null;
        $cursor = $this->createStub(CursorInterface::class);
        $collection = $this->createStub(Collection::class);
        $collection->method('find')->willReturnCallback(function (array $filter, array $options = []) use (&$seenOptions, $cursor): Stub {
            $seenOptions = $options;

            return $cursor;
        });

        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getCollection')->willReturn($collection);
        $connection = new Connection(['name' => 'run_session_opt', 'driver' => $driver]);

        $sessionRef = new ReflectionProperty(Connection::class, 'session');
        $sessionRef->setValue($connection, $liveSession);

        try {
            $query = $this->createStub(SelectQuery::class);
            $query->method('compile')->willReturn([
                'type' => 'find',
                'collection' => 'items',
                'filter' => [],
                'options' => [],
            ]);
            $query->method('getConnectionRole')->willReturn(Connection::ROLE_WRITE);

            $connection->run($query);

            $this->assertIsArray($seenOptions);
            $this->assertSame($liveSession, $seenOptions['session'] ?? null);
        } finally {
            $sessionRef->setValue($connection, null);
            try {
                $liveSession->endSession();
            } catch (Throwable) {
                // Ignore cleanup failures.
            }
        }
    }
}
