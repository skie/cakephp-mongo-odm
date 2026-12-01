<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\TestSuite;

use Cake\Core\Exception\CakeException;
use Cake\Datasource\ConnectionInterface;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\DriverInterface;
use Crustum\Mongo\Datasource\SchemaCollectionInterface;
use Crustum\Mongo\TestSuite\TestFixture;
use MongoDB\BSON\ObjectId;
use MongoDB\Collection;
use MongoDB\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Throwable;

/**
 * Tests the Mongo data-only fixture.
 */
#[CoversClass(TestFixture::class)]
class TestFixtureTest extends TestCase
{
    /**
     * @return void
     */
    public function testConstructorRejectsNonTestConnection(): void
    {
        $this->expectException(CakeException::class);

        new class extends TestFixture {
            public string $connection = 'mongo';
        };
    }

    /**
     * @return void
     */
    public function testAccessors(): void
    {
        $fixture = new TestFixture();
        $fixture->collection = 'th_probe';
        $fixture->connection = 'test_mongo';

        $this->assertSame('test_mongo', $fixture->connection());
        $this->assertSame('th_probe', $fixture->sourceName());
        $this->assertSame([], $fixture->created);

        $db = ConnectionManager::get('test_mongo');
        $fixture->createConstraints($db);
        $fixture->dropConstraints($db);
        $this->assertTrue(true);
    }

    /**
     * @return void
     */
    public function testLifecycleRejectsNonMongoConnection(): void
    {
        $fixture = new TestFixture();
        $fixture->collection = 'th_probe';
        $fixture->records = [['_id' => 1]];

        $db = $this->createStub(ConnectionInterface::class);

        $this->assertFalse($fixture->create($db));
        $this->assertFalse($fixture->insert($db));
        $this->assertFalse($fixture->drop($db));
        $this->assertFalse($fixture->truncate($db));
    }

    /**
     * @return void
     */
    public function testInsertWithoutRecords(): void
    {
        $fixture = new TestFixture();
        $fixture->collection = 'th_probe';

        $db = ConnectionManager::get('test_mongo');
        $this->assertFalse($fixture->insert($db));
    }

    /**
     * @return void
     */
    public function testCreateDropLifecycle(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_lifecycle';
        $fixture->connection = 'test_mongo';

        try {
            $this->assertTrue($fixture->create($db));
            $this->assertContains('test_mongo', $fixture->created);
            $this->assertTrue($fixture->create($db));

            $names = [];
            foreach ($db->getDatabase()->listCollections() as $info) {
                $names[] = $info->getName();
            }
            $this->assertContains('th_fixture_lifecycle', $names);

            $this->assertTrue($fixture->drop($db));
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_lifecycle');
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return void
     */
    public function testCreateEmptyCollectionName(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();

        $this->assertFalse($fixture->create($db));
    }

    /**
     * @return void
     */
    public function testCreateWithSchemaIndex(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_indexed';
        $fixture->connection = 'test_mongo';
        $fixture->schema = ['title' => 1];

        try {
            $this->assertTrue($fixture->create($db));
            $this->assertNotEmpty($db->getCollection('th_fixture_indexed')->listIndexes());
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_indexed');
            } catch (Throwable) {
            }
        }
    }

    /**
     * Dropping a missing collection is a server-side no-op.
     *
     * @return void
     */
    public function testDropMissingCollection(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_missing';
        $fixture->connection = 'test_mongo';

        $this->assertTrue($fixture->drop($db));
    }

    /**
     * @return void
     */
    public function testInsertRemapsIds(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_insert';
        $fixture->connection = 'test_mongo';
        $fixture->records = [
            ['id' => '0000000000000000000000aa', 'title' => 'First'],
            ['_id' => '000000000000000000000001', 'title' => 'Second'],
        ];

        try {
            $this->assertTrue($fixture->create($db));
            $this->assertTrue($fixture->insert($db));

            $collection = $db->getCollection('th_fixture_insert');
            $this->assertSame(2, $collection->countDocuments());

            $first = $collection->findOne(['title' => 'First']);
            $this->assertNotNull($first);
            $this->assertArrayNotHasKey('id', (array)$first);
            $this->assertInstanceOf(ObjectId::class, $first['_id']);

            $second = $collection->findOne(['title' => 'Second']);
            $this->assertNotNull($second);
            $this->assertInstanceOf(ObjectId::class, $second['_id']);
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_insert');
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return void
     */
    public function testInsertConvertsTypedFields(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'articles';
        $fixture->connection = 'test_mongo';
        $fixture->records = [
            ['title' => 'Probe Title XYZ', 'body' => 'Probe Body'],
        ];

        try {
            $this->assertTrue($fixture->insert($db));

            $stored = $db->getCollection('articles')->findOne(['title' => 'Probe Title XYZ']);
            $this->assertNotNull($stored);
            $this->assertSame('Probe Body', $stored['body']);
        } finally {
            $db->getCollection('articles')->deleteMany(['title' => 'Probe Title XYZ']);
        }
    }

    /**
     * Schema metadata failures fall back to naming conventions.
     *
     * @return void
     */
    public function testInsertWithoutSchemaMetadata(): void
    {
        $db = $this->mongo();
        /** @var array<string, mixed> $config */
        $config = ConnectionManager::getConfig('test_mongo');
        $connection = new class ($config) extends Connection {
            public function getSchemaCollection(): SchemaCollectionInterface
            {
                throw new RuntimeException('schema unavailable');
            }
        };

        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_noschema';
        $fixture->connection = 'test_mongo';
        $fixture->records = [
            ['_id' => '000000000000000000000003', 'title' => 'Hex'],
            ['_id' => 'plain', 'title' => 'Plain'],
        ];

        try {
            $this->assertTrue($fixture->create($connection));
            $this->assertTrue($fixture->insert($connection));

            $collection = $connection->getCollection('th_fixture_noschema');
            $hex = $collection->findOne(['title' => 'Hex']);
            $this->assertNotNull($hex);
            $this->assertInstanceOf(ObjectId::class, $hex['_id']);

            $plain = $collection->findOne(['title' => 'Plain']);
            $this->assertNotNull($plain);
            $this->assertSame('plain', $plain['_id']);
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_noschema');
            } catch (Throwable) {
            }
        }
    }

    /**
     * Driver failures surface as false instead of bubbling up.
     *
     * @return void
     */
    public function testLifecycleHandlesDriverFailure(): void
    {
        $db = $this->mongo();
        /** @var array<string, mixed> $config */
        $config = ConnectionManager::getConfig('test_mongo');
        $connection = new class ($config) extends Connection {
            public function getDatabase(): Database
            {
                throw new RuntimeException('driver unavailable');
            }

            public function getCollection(string $name): Collection
            {
                throw new RuntimeException('driver unavailable');
            }
        };

        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_broken';
        $fixture->connection = 'test_mongo';
        $fixture->records = [['_id' => 1]];

        $this->assertFalse($fixture->create($connection));
        $this->assertFalse($fixture->drop($connection));
        $this->assertFalse($fixture->truncate($connection));

        try {
            $db->getDatabase()->dropCollection('th_fixture_broken');
        } catch (Throwable) {
        }
    }

    /**
     * Records are skipped when the driver is not a Mongo driver.
     *
     * @return void
     */
    public function testInsertSkipsNonMongoDriver(): void
    {
        $db = $this->mongo();
        /** @var array<string, mixed> $config */
        $config = ConnectionManager::getConfig('test_mongo');
        $realDatabase = $db->getDatabase();
        $driver = $this->createStub(DriverInterface::class);
        $connection = new class ($config, $realDatabase, $driver) extends Connection {
            /**
             * @param array<string, mixed> $config
             */
            public function __construct(
                array $config,
                private Database $database,
                private DriverInterface $driver,
            ) {
                parent::__construct($config);
            }

            public function getDatabase(): Database
            {
                return $this->database;
            }

            public function getDriver(string $role = self::ROLE_WRITE): DriverInterface
            {
                return $this->driver;
            }
        };

        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_nondriver';
        $fixture->connection = 'test_mongo';
        $fixture->records = [['title' => 'Skipped']];

        try {
            $this->assertTrue($fixture->create($connection));
            $this->assertTrue($fixture->insert($connection));
            $this->assertSame(0, $connection->getCollection('th_fixture_nondriver')->countDocuments());
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_nondriver');
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return void
     */
    public function testTruncateEmptiesCollection(): void
    {
        $db = $this->mongo();
        $fixture = new TestFixture();
        $fixture->collection = 'th_fixture_truncate';
        $fixture->connection = 'test_mongo';
        $fixture->records = [['_id' => 1], ['_id' => 2]];

        try {
            $this->assertTrue($fixture->create($db));
            $this->assertTrue($fixture->insert($db));
            $this->assertTrue($fixture->truncate($db));

            $collection = $db->getCollection('th_fixture_truncate');
            $this->assertSame(0, $collection->countDocuments());
        } finally {
            try {
                $db->getDatabase()->dropCollection('th_fixture_truncate');
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return \Crustum\Mongo\Database\Connection
     */
    private function mongo(): Connection
    {
        try {
            $connection = ConnectionManager::get('test_mongo');
            assert($connection instanceof Connection);
            $connection->getDatabase()->command(['ping' => 1]);

            return $connection;
        } catch (Throwable $throwable) {
            $this->markTestSkipped('Live MongoDB (test_mongo) is not available: ' . $throwable->getMessage());
        }
    }
}
