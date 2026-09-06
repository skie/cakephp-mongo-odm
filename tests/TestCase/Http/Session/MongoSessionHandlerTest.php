<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Http\Session;

use Cake\Datasource\ConnectionManager;
use Cake\ORM\Entity;
use Crustum\Mongo\Http\Session\MongoSessionHandler;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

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
}
