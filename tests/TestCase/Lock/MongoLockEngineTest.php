<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Lock;

use Cake\Datasource\ConnectionManager;
use Cake\Lock\AcquiredLock;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Lock\MongoLockEngine;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

/**
 * Tests the MongoDB lock engine.
 *
 * Ported from `Cake\Test\TestCase\Lock\Engine\RedisLockEngineTest`
 * (token map: `RedisLockEngine` → `MongoLockEngine`, Redis extension guard →
 * Mongo ping skip-guard, `keys('test_lock_*')` cleanup → `deleteMany`,
 * `ttl()` assertion → `expires_at` document read). Added Mongo-only cases:
 * TTL-index creation, invalid lottery, non-positive TTL, takeover after
 * expiry, refresh of an expired lock, unknown connection init failure.
 *
 * Every test requires a live `test_mongo_db` (Mongo ping); without it the
 * test is explicitly skipped, never silently green.
 */
#[CoversClass(MongoLockEngine::class)]
class MongoLockEngineTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Lock\MongoLockEngine|null
     */
    protected ?MongoLockEngine $engine = null;

    /**
     * Collection holding the test lock documents.
     *
     * @var string
     */
    protected string $collection = 'mongo_lock_test';

    /**
     * setUp method.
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

        $this->engine = new MongoLockEngine();
        $result = $this->engine->init([
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'prefix' => 'test_lock_',
        ]);

        if (!$result) {
            $this->markTestSkipped('Could not initialize the Mongo lock engine.');
        }

        $this->cleanupTestLocks();
    }

    /**
     * tearDown method.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->engine instanceof MongoLockEngine) {
            $this->cleanupTestLocks();
        }
    }

    /**
     * Clean up test locks.
     *
     * @return void
     */
    protected function cleanupTestLocks(): void
    {
        try {
            $connection = ConnectionManager::get('test_mongo');
            assert($connection instanceof Connection);
            $connection->getCollection($this->collection)->deleteMany([]);
        } catch (Throwable) {
        }
    }

    /**
     * Reads a raw lock document by resource name.
     *
     * @param string $resource Resource identifier.
     * @return array<string, mixed>|null The lock document, if present.
     */
    protected function readLockDocument(string $resource): ?array
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $found = $connection->getCollection($this->collection)->findOne(['_id' => 'test_lock_' . $resource]);
        if ($found === null) {
            return null;
        }

        return (array)$found;
    }

    /**
     * Backdates a lock document into the past, simulating expiry without waiting.
     *
     * @param string $resource Resource identifier.
     * @return void
     */
    protected function expireLockDocument(string $resource): void
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $connection->getCollection($this->collection)->updateOne(
            ['_id' => 'test_lock_' . $resource],
            ['$set' => ['expires_at' => new UTCDateTime(1)]],
        );
    }

    /**
     * Test acquire() returns AcquiredLock.
     *
     * @return void
     */
    public function testAcquire(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);

        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertSame('test-resource', $lock->getResource());
        $this->assertSame(60, $lock->getTtl());
        $this->assertNotEmpty($lock->getToken());
    }

    /**
     * Test acquire() fails when resource is already locked.
     *
     * @return void
     */
    public function testAcquireFailsWhenLocked(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock1 = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock1);

        $lock2 = $this->engine->acquire('test-resource', 60);
        $this->assertNull($lock2);
    }

    /**
     * Test release() works correctly.
     *
     * @return void
     */
    public function testRelease(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $result = $this->engine->release($lock);
        $this->assertTrue($result);

        $lock2 = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock2);
    }

    /**
     * Test release() fails with wrong token.
     *
     * @return void
     */
    public function testReleaseFailsWithWrongToken(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $fakeLock = new AcquiredLock('test-resource', 'wrong-token', 60, microtime(true));

        $result = $this->engine->release($fakeLock);
        $this->assertFalse($result);

        $this->assertTrue($this->engine->isLocked('test-resource'));
    }

    /**
     * Test isLocked() returns correct status.
     *
     * @return void
     */
    public function testIsLocked(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $this->assertFalse($this->engine->isLocked('test-resource'));

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertTrue($this->engine->isLocked('test-resource'));

        $this->engine->release($lock);
        $this->assertFalse($this->engine->isLocked('test-resource'));
    }

    /**
     * Test refresh() extends TTL.
     *
     * @return void
     */
    public function testRefresh(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 10);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $result = $this->engine->refresh($lock, 120);
        $this->assertTrue($result);

        $doc = $this->readLockDocument('test-resource');
        $this->assertNotNull($doc);
        $this->assertInstanceOf(UTCDateTime::class, $doc['expires_at'] ?? null);
        assert($doc['expires_at'] instanceof UTCDateTime);
        $this->assertGreaterThan(time() + 100, $doc['expires_at']->toDateTime()->getTimestamp());
    }

    /**
     * Test refresh() fails with wrong token.
     *
     * @return void
     */
    public function testRefreshFailsWithWrongToken(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $fakeLock = new AcquiredLock('test-resource', 'wrong-token', 60, microtime(true));

        $result = $this->engine->refresh($fakeLock, 120);
        $this->assertFalse($result);
    }

    /**
     * Test forceRelease() works without ownership.
     *
     * @return void
     */
    public function testForceRelease(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertTrue($this->engine->isLocked('test-resource'));

        $result = $this->engine->forceRelease('test-resource');
        $this->assertTrue($result);

        $this->assertFalse($this->engine->isLocked('test-resource'));
    }

    /**
     * Test acquireBlocking() waits for lock.
     *
     * @return void
     */
    public function testAcquireBlocking(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquireBlocking('test-resource', 60, 5, 100);

        $this->assertInstanceOf(AcquiredLock::class, $lock);
    }

    /**
     * Test acquireBlocking() times out.
     *
     * @return void
     */
    public function testAcquireBlockingTimeout(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock1 = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock1);

        $start = microtime(true);
        $lock2 = $this->engine->acquireBlocking('test-resource', 60, 1, 100);
        $elapsed = microtime(true) - $start;

        $this->assertNull($lock2);
        $this->assertGreaterThan(0.9, $elapsed);
        $this->assertLessThan(1.5, $elapsed);
    }

    /**
     * Test lock expires automatically after TTL.
     *
     * @return void
     */
    public function testLockExpiresAfterTtl(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertTrue($this->engine->isLocked('test-resource'));

        $this->expireLockDocument('test-resource');

        $this->assertFalse($this->engine->isLocked('test-resource'));

        $lock2 = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock2);
    }

    /**
     * Test concurrent locks on different resources.
     *
     * @return void
     */
    public function testConcurrentLocksOnDifferentResources(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock1 = $this->engine->acquire('resource-1', 60);
        $lock2 = $this->engine->acquire('resource-2', 60);
        $lock3 = $this->engine->acquire('resource-3', 60);

        $this->assertInstanceOf(AcquiredLock::class, $lock1);
        $this->assertInstanceOf(AcquiredLock::class, $lock2);
        $this->assertInstanceOf(AcquiredLock::class, $lock3);

        $this->assertTrue($this->engine->release($lock1));
        $this->assertTrue($this->engine->release($lock2));
        $this->assertTrue($this->engine->release($lock3));
    }

    /**
     * An expired lock document is taken over by the next acquirer.
     *
     * @return void
     */
    public function testAcquireAfterExpiry(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->expireLockDocument('test-resource');

        $lock2 = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock2);
        $this->assertNotSame($lock->getToken(), $lock2->getToken());
    }

    /**
     * Refreshing an expired lock fails: the lock was already lost.
     *
     * @return void
     */
    public function testRefreshExpiredReturnsFalse(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);

        $this->expireLockDocument('test-resource');

        $this->assertFalse($this->engine->refresh($lock, 60));
    }

    /**
     * Non-positive TTLs cannot be acquired or refreshed.
     *
     * @return void
     */
    public function testAcquireWithNonPositiveTtlReturnsNull(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $this->assertNull($this->engine->acquire('test-resource', 0));

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertFalse($this->engine->refresh($lock, 0));
    }

    /**
     * init() fails when the connection alias is unknown or not Mongo.
     *
     * @return void
     */
    public function testInitFailsWithUnknownConnection(): void
    {
        $engine = new MongoLockEngine();
        $this->assertFalse($engine->init(['connection' => 'missing_conn_xyz']));

        $engine = new MongoLockEngine();
        $this->assertFalse($engine->init(['connection' => 'test']));
    }

    /**
     * init() rejects a lottery pair that is not integers with chance <= total.
     *
     * @return void
     */
    public function testInvalidLotteryThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MongoLockEngine()->init(['connection' => 'test_mongo', 'lottery' => [5, 2]]);
    }

    /**
     * createTTLIndex() creates only the `expires_at` TTL index.
     *
     * @return void
     */
    public function testCreateTTLIndex(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $this->engine->createTTLIndex();

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $found = false;
        foreach ($connection->getCollection($this->collection)->listIndexes() as $index) {
            $key = (array)$index['key'];
            if (($key['expires_at'] ?? null) == 1) {
                $found = true;
                $this->assertSame(0, $index['expireAfterSeconds'] ?? null);
            }
        }

        $this->assertTrue($found);
    }

    /**
     * Test init() accepts a connection instance and exposes it.
     *
     * @return void
     */
    public function testInitAcceptsConnectionInstance(): void
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);

        $engine = new MongoLockEngine();
        $this->assertTrue($engine->init([
            'connection' => $connection,
            'collection' => $this->collection,
            'prefix' => 'test_lock_',
        ]));
        $this->assertSame($connection, $engine->getConnection());
    }

    /**
     * Test init() rejects a non-array lottery.
     *
     * @return void
     */
    public function testInitRejectsNonArrayLottery(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MongoLockEngine()->init(['connection' => 'test_mongo', 'lottery' => 'often']);
    }

    /**
     * Test init() creates the TTL index when enabled.
     *
     * Uses a dedicated collection: the index expires documents immediately.
     *
     * @return void
     */
    public function testInitCreatesTtlIndex(): void
    {
        $collection = 'mongo_lock_ttl_test';
        $engine = new MongoLockEngine();
        $this->assertTrue($engine->init([
            'connection' => 'test_mongo',
            'collection' => $collection,
            'prefix' => 'test_lock_',
            'ttlIndex' => true,
        ]));

        try {
            $connection = ConnectionManager::get('test_mongo');
            assert($connection instanceof Connection);
            $found = false;
            foreach ($connection->getCollection($collection)->listIndexes() as $index) {
                $key = (array)$index['key'];
                if (($key['expires_at'] ?? null) == 1) {
                    $found = true;
                }
            }

            $this->assertTrue($found);
        } finally {
            try {
                $connection->getDatabase()->dropCollection($collection);
            } catch (Throwable) {
            }
        }
    }

    /**
     * Test pruning is skipped when the lottery is not an array.
     *
     * @return void
     */
    public function testMaybePruneSkipsNonArrayLottery(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $this->engine->setConfig('lottery', 'never', false);

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
    }

    /**
     * Test a guaranteed lottery prunes expired locks on acquisition.
     *
     * @return void
     */
    public function testMaybePruneRemovesExpiredLocks(): void
    {
        assert($this->engine instanceof MongoLockEngine);
        $this->engine->setConfig('lottery', [1, 1], false);

        $stale = $this->engine->acquire('stale-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $stale);
        $this->expireLockDocument('stale-resource');

        $lock = $this->engine->acquire('test-resource', 60);
        $this->assertInstanceOf(AcquiredLock::class, $lock);
        $this->assertNull($this->readLockDocument('stale-resource'));
    }
}
