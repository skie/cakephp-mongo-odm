<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Http\Session;

use Cake\Datasource\ConnectionManager;
use Cake\Datasource\RepositoryInterface;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Database\Schema\SchemaCollection;
use Crustum\Mongo\Http\Session\MongoSessionHandler;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\ODM\Query\UnhydratedSelectQuery;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use MongoDB\BSON\Binary;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Mongo session handler test.
 *
 * Ported from `Cake\Test\TestCase\Http\Session\DatabaseSessionTest`
 * (token map: `DatabaseSession` → `MongoSessionHandler`, `Table` →
 * `BaseCollection`, `getTableLocator()` → `getCollectionLocator()`,
 * `core.Sessions` fixture → `plugin.Crustum/Mongo.Sessions`, `test`
 * connection → `test_mongo`). Every test requires a live `test_mongo`
 * (Mongo ping); without it the test is explicitly skipped, never silently
 * green.
 *
 * Added Mongo-only case: expired documents read as `''` without `gc()`.
 */
#[CoversClass(MongoSessionHandler::class)]
class MongoSessionHandlerTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = ['plugin.Crustum/Mongo.Sessions'];

    /**
     * @var \Crustum\Mongo\Http\Session\MongoSessionHandler
     */
    protected MongoSessionHandler $storage;

    /**
     * setUp
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        try {
            ConnectionManager::get('test_mongo')->getDatabase()->command(['ping' => 1]);
        } catch (Throwable $throwable) {
            $this->markTestSkipped('Live MongoDB (test_mongo) is not available: ' . $throwable->getMessage());
        }

        static::setAppNamespace();
        $this->storage = new MongoSessionHandler([
            'collectionLocator' => $this->getCollectionLocator(),
        ]);
    }

    /**
     * tearDown
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->storage);
        parent::tearDown();
    }

    /**
     * test that constructor sets the right things up.
     *
     * @return void
     */
    public function testConstructionSettings(): void
    {
        $this->getCollectionLocator()->clear();
        $handler = new MongoSessionHandler([
            'collectionLocator' => $this->getCollectionLocator(),
        ]);

        $sessions = $handler->getCollection();
        $this->assertInstanceOf(BaseCollection::class, $sessions);
        $this->assertSame('Sessions', $sessions->getAlias());
        $this->assertSame(ConnectionManager::get('test_mongo'), $sessions->getConnection());
        $this->assertSame('sessions', $sessions->getCollection());
    }

    /**
     * test opening the session
     *
     * @return void
     */
    public function testOpen(): void
    {
        $this->assertTrue($this->storage->open('', ''));
    }

    /**
     * test write()
     *
     * @return void
     */
    public function testWrite(): void
    {
        $result = $this->storage->write('foo', 'Some value');
        $this->assertTrue($result);

        $doc = $this->storage->getCollection()->get('foo');
        $expires = $doc->get('expires');
        $expected = time() + (int)ini_get('session.gc_maxlifetime');
        $this->assertWithinRange($expected, (int)$expires, 5);
    }

    /**
     * testReadAndWriteWithDatabaseStorage method
     *
     * @return void
     */
    public function testWriteEmptySessionId(): void
    {
        $result = $this->storage->write('', 'This is a Test');
        $this->assertFalse($result);
    }

    /**
     * test read()
     *
     * @return void
     */
    public function testRead(): void
    {
        $this->storage->write('foo', 'Some value');

        $result = $this->storage->read('foo');
        $expected = 'Some value';
        $this->assertSame($expected, $result);

        $result = $this->storage->read('made up value');
        $this->assertSame('', $result);
    }

    /**
     * test blowing up the session.
     *
     * @return void
     */
    public function testDestroy(): void
    {
        $this->assertTrue($this->storage->write('foo', 'Some value'));

        $this->assertTrue($this->storage->destroy('foo'), 'Destroy failed');
        $this->assertSame('', $this->storage->read('foo'), 'Value still present.');
        $this->assertTrue($this->storage->destroy('foo'), 'Destroy should always return true');
    }

    /**
     * test the garbage collector
     *
     * @return void
     */
    public function testGc(): void
    {
        $this->getCollectionLocator()->clear();

        $storage = new MongoSessionHandler([
            'collectionLocator' => $this->getCollectionLocator(),
        ]);
        $storage->setTimeout(0);
        $storage->write('foo', 'Some value');

        sleep(1);
        $storage->gc(0);
        $this->assertSame('', $storage->read('foo'));
    }

    /**
     * Tests serializing an entity
     *
     * The payload is stored as a plain string (cake-way), so any
     * consumer — including non-PHP readers — sees the raw bytes.
     *
     * @return void
     */
    public function testSerializeEntity(): void
    {
        $entity = new Entity();
        $entity->value = 'something';

        $this->storage->write('key', serialize($entity));

        $raw = $this->getMongoConnection()->getCollection('sessions')->findOne(['_id' => 'key']);
        $this->assertNotNull($raw);
        $this->assertSame(serialize($entity), (string)$raw['data']);

        $this->assertSame(serialize($entity), $this->storage->read('key'));
    }

    /**
     * Expired documents read as empty without gc().
     *
     * @return void
     */
    public function testReadExpiredReturnsEmpty(): void
    {
        $this->storage->write('expired', 'Some value');

        $this->getMongoConnection()->getCollection('sessions')->updateOne(
            ['_id' => 'expired'],
            ['$set' => ['expires' => 1]],
        );

        $this->assertSame('', $this->storage->read('expired'));
    }

    /**
     * test closing the session
     *
     * @return void
     */
    public function testClose(): void
    {
        $this->assertTrue($this->storage->close());
    }

    /**
     * test write() with a zero id
     *
     * @return void
     */
    public function testWriteZeroSessionId(): void
    {
        $this->assertFalse($this->storage->write('0', 'This is a Test'));
    }

    /**
     * test read() of binary payloads
     *
     * @return void
     */
    public function testReadBinaryData(): void
    {
        $this->getMongoConnection()->getCollection('sessions')->insertOne([
            '_id' => 'binary-session',
            'data' => new Binary('bytes', Binary::TYPE_GENERIC),
            'expires' => time() + 100,
        ]);

        try {
            $this->assertSame('bytes', $this->storage->read('binary-session'));
        } finally {
            $this->storage->destroy('binary-session');
        }
    }

    /**
     * test read() of documents without payload
     *
     * @return void
     */
    public function testReadMissingData(): void
    {
        $this->getMongoConnection()->getCollection('sessions')->insertOne([
            '_id' => 'nodata-session',
            'expires' => time() + 100,
        ]);

        try {
            $this->assertSame('', $this->storage->read('nodata-session'));
        } finally {
            $this->storage->destroy('nodata-session');
        }
    }

    /**
     * test construction with an explicit model alias
     *
     * @return void
     */
    public function testConstructionWithModel(): void
    {
        $this->getCollectionLocator()->clear();

        $handler = new MongoSessionHandler([
            'collectionLocator' => $this->getCollectionLocator(),
            'model' => 'Sessions',
        ]);

        $sessions = $handler->getCollection();
        $this->assertInstanceOf(BaseCollection::class, $sessions);
        $this->assertSame('Sessions', $sessions->getAlias());
    }

    /**
     * test construction rejects a model that is not a collection
     *
     * @return void
     */
    public function testConstructionRejectsNonCollectionModel(): void
    {
        $locator = $this->getCollectionLocator();
        $locator->set('CustomSessions', new Table([
            'alias' => 'CustomSessions',
            'connection' => ConnectionManager::get('test'),
        ]));

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('`CustomSessions` alias must resolve');

            new MongoSessionHandler([
                'collectionLocator' => $locator,
                'model' => 'CustomSessions',
            ]);
        } finally {
            $locator->remove('CustomSessions');
        }
    }

    /**
     * test construction rejects a sessions alias that is not a collection
     *
     * @return void
     */
    public function testConstructionRejectsNonCollectionSessions(): void
    {
        $locator = $this->getCollectionLocator();
        $had = $locator->exists('Sessions') ? $locator->get('Sessions') : null;
        $locator->set('Sessions', new Table([
            'alias' => 'Sessions',
            'connection' => ConnectionManager::get('test'),
        ]));

        try {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('`Sessions` alias must resolve');

            new MongoSessionHandler(['collectionLocator' => $locator]);
        } finally {
            if ($had instanceof RepositoryInterface) {
                $locator->set('Sessions', $had);
            } else {
                $locator->remove('Sessions');
            }
        }
    }

    /**
     * Non-string in-memory `_id` is rebuilt and a missing live collection
     * is created with the sessions validator.
     *
     * Uses an isolated locator and a unique physical collection so the
     * shared `sessions` collection is never mutated.
     *
     * @return void
     */
    public function testEnsureSchemaRebuildsAndCreatesValidator(): void
    {
        $name = 'sessions_rebuild_probe';
        $locator = new CollectionLocator();
        $sessions = $locator->get('Sessions', ['collection' => $name, 'allowFallbackClass' => true]);
        assert($sessions instanceof BaseCollection);
        $sessions->setSchemaFromArray([
            '_id' => ['type' => 'objectid'],
            'data' => ['type' => 'string'],
            'expires' => ['type' => 'integer'],
        ]);

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $database = $connection->getDatabase();
        $database->dropCollection($name);

        try {
            $handler = new MongoSessionHandler(['collectionLocator' => $locator]);

            $this->assertSame($name, $handler->getCollection()->getCollection());
            $this->assertSame('string', $handler->getCollection()->getSchema()->getColumnType('_id'));

            $live = $connection->getSchemaCollection()->describe($name);
            $this->assertSame('string', $live->getColumnType('_id'));

            $this->assertTrue($handler->write('probe', 'payload'));
            $this->assertSame('payload', $handler->read('probe'));
        } finally {
            $database->dropCollection($name);
        }
    }

    /**
     * A live validator with a non-string `_id` is repaired via `collMod`.
     *
     * Uses an isolated physical collection so the shared `sessions`
     * collection is never mutated.
     *
     * @return void
     */
    public function testEnsureValidatorFixesWrongLiveValidator(): void
    {
        $name = 'sessions_collmod_probe';
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $database = $connection->getDatabase();
        $database->dropCollection($name);
        $database->createCollection($name, ['validator' => ['$jsonSchema' => [
            'bsonType' => 'object',
            'properties' => ['_id' => ['bsonType' => 'objectId']],
        ]]]);

        $before = $connection->getSchemaCollection()->describe($name);
        $this->assertNotSame('string', $before->getColumnType('_id'));

        $locator = new CollectionLocator();
        $sessions = $locator->get('Sessions', ['collection' => $name, 'allowFallbackClass' => true]);
        assert($sessions instanceof BaseCollection);
        $sessions->setSchemaFromArray(['_id' => ['type' => 'string']]);

        try {
            new MongoSessionHandler(['collectionLocator' => $locator]);

            $live = $connection->getSchemaCollection()->describe($name);
            $this->assertSame('string', $live->getColumnType('_id'));
        } finally {
            $database->dropCollection($name);
        }
    }

    /**
     * The validator step is skipped when the collection has no connection.
     *
     * @return void
     */
    public function testEnsureValidatorSkipsWithoutConnection(): void
    {
        $collection = $this->createStub(BaseCollection::class);
        $collection->method('getSchema')->willReturn(
            new CollectionSchema('sessions_null_conn')->addField('_id', 'string'),
        );
        $collection->method('getConnection')->willReturn(null);

        $locator = new CollectionLocator();
        $locator->set('Sessions', $collection);

        $handler = new MongoSessionHandler(['collectionLocator' => $locator]);
        $this->assertSame($collection, $handler->getCollection());
    }

    /**
     * Schema introspection failures abort the ensure chain silently.
     *
     * @return void
     */
    public function testEnsureSchemaReturnsWhenSchemaFails(): void
    {
        $collection = $this->createStub(BaseCollection::class);
        $collection->method('getSchema')->willThrowException(new RuntimeException('no schema'));

        $locator = new CollectionLocator();
        $locator->set('Sessions', $collection);

        $handler = new MongoSessionHandler(['collectionLocator' => $locator]);
        $this->assertSame($collection, $handler->getCollection());
    }

    /**
     * Live schema failures abort the validator step silently.
     *
     * @return void
     */
    public function testEnsureValidatorReturnsWhenDescribeFails(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getSchemaCollection')->willThrowException(new RuntimeException('no describe'));

        $collection = $this->createStub(BaseCollection::class);
        $collection->method('getSchema')->willReturn(
            new CollectionSchema('sessions_describe_fail')->addField('_id', 'string'),
        );
        $collection->method('getConnection')->willReturn($connection);
        $collection->method('getCollection')->willReturn('sessions_describe_fail');

        $locator = new CollectionLocator();
        $locator->set('Sessions', $collection);

        $handler = new MongoSessionHandler(['collectionLocator' => $locator]);
        $this->assertSame($collection, $handler->getCollection());
    }

    /**
     * Validator write failures abort silently.
     *
     * @return void
     */
    public function testEnsureValidatorReturnsWhenWriteFails(): void
    {
        $schemas = $this->createStub(SchemaCollection::class);
        $schemas->method('describe')->willReturn(new CollectionSchema('sessions_write_fail'));

        $connection = $this->createStub(Connection::class);
        $connection->method('getSchemaCollection')->willReturn($schemas);
        $connection->method('getDatabase')->willThrowException(new RuntimeException('no write'));

        $collection = $this->createStub(BaseCollection::class);
        $collection->method('getSchema')->willReturn(
            new CollectionSchema('sessions_write_fail')->addField('_id', 'string'),
        );
        $collection->method('getConnection')->willReturn($connection);
        $collection->method('getCollection')->willReturn('sessions_write_fail');

        $locator = new CollectionLocator();
        $locator->set('Sessions', $collection);

        $handler = new MongoSessionHandler(['collectionLocator' => $locator]);
        $this->assertSame($collection, $handler->getCollection());
    }

    /**
     * test read() of stream payloads
     *
     * @return void
     */
    public function testReadResourceData(): void
    {
        $stream = fopen('php://memory', 'r+b');
        assert(is_resource($stream));
        fwrite($stream, 'stream-payload');
        rewind($stream);

        try {
            $query = $this->createStub(UnhydratedSelectQuery::class);
            $query->method('select')->willReturnSelf();
            $query->method('where')->willReturnSelf();
            $query->method('first')->willReturn(['data' => $stream]);

            $collection = $this->createStub(BaseCollection::class);
            $collection->method('getSchema')->willReturn(
                new CollectionSchema('sessions_resource')->addField('_id', 'string'),
            );
            $collection->method('getConnection')->willReturn(null);
            $collection->method('getPrimaryKey')->willReturn('_id');
            $collection->method('unhydratedFind')->willReturn($query);

            $locator = new CollectionLocator();
            $locator->set('Sessions', $collection);

            $handler = new MongoSessionHandler(['collectionLocator' => $locator]);
            $this->assertSame('stream-payload', $handler->read('any-id'));
        } finally {
            fclose($stream);
        }
    }

    /**
     * test read() of documents with an unexpected payload type
     *
     * @return void
     */
    public function testReadUnexpectedDataTypeReturnsEmpty(): void
    {
        $this->getMongoConnection()->getCollection('sessions')->insertOne([
            '_id' => 'weird-session',
            'data' => 42,
            'expires' => time() + 100,
        ]);

        try {
            $this->assertSame('', $this->storage->read('weird-session'));
        } finally {
            $this->storage->destroy('weird-session');
        }
    }
}
