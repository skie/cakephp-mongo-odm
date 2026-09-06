<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Cache;

use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Cache\MongoCacheEngine;
use Crustum\Mongo\Database\Connection;
use DateInterval;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Throwable;

/**
 * Tests the MongoDB cache engine.
 *
 * Ported from `Cake\Test\TestCase\Cache\Engine\RedisEngineTest` (token map:
 * `RedisEngine` → `MongoCacheEngine`, `redis` config → `mongo_cache`, Redis
 * extension/`fsockopen` probe → Mongo ping skip-guard). Dropped Redis-only
 * cases: DSN configs, mocked connect variants, multi-database, `deleteAsync`,
 * flush-based and blocking clears, `allowedClasses` matrix (no hardening in
 * the template — follow-up). Added Mongo-only cases: `touch()`, `forever()`,
 * TTL-index creation, expired-entry purge, invalid lottery.
 *
 * Every test requires a live `test_mongo_db` (Mongo ping); without it the
 * test is explicitly skipped, never silently green.
 */
#[CoversClass(MongoCacheEngine::class)]
class MongoCacheEngineTest extends TestCase
{
    use EngineEventsTrait;

    /**
     * Collection holding the test cache documents.
     *
     * @var string
     */
    protected string $collection = 'mongo_cache_test';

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

        Cache::enable();
        $this->engine = 'mongo_cache';
        $this->configCache();
        $this->wipeCollection($this->collection);
    }

    /**
     * tearDown method.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->wipeCollection($this->collection);
        $this->wipeCollection('mongo_cache_a');
        $this->wipeCollection('mongo_cache_b');
        Cache::drop('mongo_cache');
        Cache::drop('mongo_cache2');
        Cache::drop('mongo_groups');
        Cache::drop('mongo_helper');
        parent::tearDown();
    }

    /**
     * Configures the `mongo_cache` Cache config for testing.
     *
     * @param array<string, mixed> $config Config overrides.
     * @return void
     */
    protected function configCache(array $config = []): void
    {
        $defaults = [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'prefix' => 'cake_',
            'duration' => 3600,
        ];
        Cache::drop('mongo_cache');
        Cache::setConfig('mongo_cache', array_merge($defaults, $config));
    }

    /**
     * Removes every document from a test collection.
     *
     * @param string $name Collection name.
     * @return void
     */
    protected function wipeCollection(string $name): void
    {
        try {
            $connection = ConnectionManager::get('test_mongo');
        } catch (Throwable) {
            return;
        }

        assert($connection instanceof Connection);
        $connection->getCollection($name)->deleteMany([]);
    }

    /**
     * Backdates a storage key into the past, simulating expiry without waiting.
     *
     * @param string $storageKey Prefixed storage key.
     * @return void
     */
    protected function expireStorageKey(string $storageKey): void
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $connection->getCollection($this->collection)->updateOne(
            ['_id' => $storageKey],
            ['$set' => ['expires_at' => new UTCDateTime(1)]],
        );
    }

    /**
     * testConfig method.
     *
     * @return void
     */
    public function testConfig(): void
    {
        $config = Cache::pool('mongo_cache')->getConfig();
        $expecting = [
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'prefix' => 'cake_',
            'duration' => 3600,
            'groups' => [],
            'lottery' => [2, 100],
            'ttlIndex' => false,
            'warnOnWriteFailures' => true,
        ];
        $this->assertEquals($expecting, $config);
    }

    /**
     * init() fails when the connection alias is unknown or not Mongo.
     *
     * @return void
     */
    public function testInitFailsWithUnknownConnection(): void
    {
        $engine = new MongoCacheEngine();
        $this->assertFalse($engine->init(['connection' => 'missing_conn_xyz']));

        $engine = new MongoCacheEngine();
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
        (new MongoCacheEngine())->init(['connection' => 'test_mongo', 'lottery' => [5, 2]]);
    }

    /**
     * Separate collections isolate entries like separate Redis databases.
     *
     * @return void
     */
    public function testMultiCollectionOperations(): void
    {
        Cache::setConfig('mongo_cache_a', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => 'mongo_cache_a',
            'prefix' => 'cake2_',
            'duration' => 3600,
        ]);
        Cache::setConfig('mongo_cache_b', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => 'mongo_cache_b',
            'prefix' => 'cake2_',
            'duration' => 3600,
        ]);

        $result = Cache::write('save_in_a', true, 'mongo_cache_a');
        $exist = Cache::read('save_in_a', 'mongo_cache_a');
        $this->assertTrue($result);
        $this->assertTrue($exist);

        $result = Cache::write('save_in_b', true, 'mongo_cache_b');
        $this->assertTrue($result);
        $exist = Cache::read('save_in_a', 'mongo_cache_b');
        $this->assertNull($exist);
        $exist = Cache::read('save_in_b', 'mongo_cache_b');
        $this->assertTrue($exist);

        Cache::delete('save_in_a', 'mongo_cache_a');
        $exist = Cache::read('save_in_a', 'mongo_cache_a');
        $this->assertNull($exist);

        Cache::delete('save_in_b', 'mongo_cache_b');
        $exist = Cache::read('save_in_b', 'mongo_cache_b');
        $this->assertNull($exist);

        Cache::drop('mongo_cache_a');
        Cache::drop('mongo_cache_b');
    }

    /**
     * test write numbers method.
     *
     * @return void
     */
    public function testWriteNumbers(): void
    {
        Cache::write('test-counter', 1, 'mongo_cache');
        $this->assertSame(1, Cache::read('test-counter', 'mongo_cache'));

        Cache::write('test-counter', 0, 'mongo_cache');
        $this->assertSame(0, Cache::read('test-counter', 'mongo_cache'));

        Cache::write('test-counter', -1, 'mongo_cache');
        $this->assertSame(-1, Cache::read('test-counter', 'mongo_cache'));
    }

    /**
     * testReadAndWriteCache method.
     *
     * @return void
     */
    public function testReadAndWriteCache(): void
    {
        $this->configCache(['duration' => 1]);

        $result = Cache::read('test', 'mongo_cache');
        $this->assertNull($result);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('test', $data, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::read('test', 'mongo_cache');
        $this->assertSame($data, $result);

        $data = [1, 2, 3];
        $this->assertTrue(Cache::write('array_data', $data, 'mongo_cache'));
        $this->assertEquals($data, Cache::read('array_data', 'mongo_cache'));

        $result = Cache::write('test', false, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::read('test', 'mongo_cache');
        $this->assertFalse($result);

        $result = Cache::write('test', null, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::read('test', 'mongo_cache');
        $this->assertNull($result);

        Cache::delete('test', 'mongo_cache');
    }

    /**
     * Objects round-trip through PHP serialize (no allowedClasses hardening).
     *
     * @return void
     */
    public function testObjectRoundTrip(): void
    {
        $this->configCache();

        $data = new stdClass();
        $data->foo = 'bar';
        $this->assertTrue(Cache::write('object', $data, 'mongo_cache'));

        $result = Cache::read('object', 'mongo_cache');
        $this->assertInstanceOf(stdClass::class, $result);
        $this->assertSame('bar', $result->foo);

        Cache::delete('object', 'mongo_cache');
    }

    /**
     * Test get with default value.
     *
     * @return void
     */
    public function testGetDefaultValue(): void
    {
        $engine = Cache::pool('mongo_cache');
        $this->assertFalse($engine->get('nope', false));
        $this->assertNull($engine->get('nope', null));
        $this->assertTrue($engine->get('nope', true));
        $this->assertSame(0, $engine->get('nope', 0));

        $engine->set('yep', 0);
        $this->assertSame(0, $engine->get('yep', false));
    }

    /**
     * Test has.
     *
     * @return void
     */
    public function testHas(): void
    {
        $engine = Cache::pool('mongo_cache');
        $this->assertFalse($engine->has('nope'));

        $engine->set('yep', 0);
        $this->assertTrue($engine->has('yep'));
    }

    /**
     * testExpiry method.
     *
     * @return void
     */
    public function testExpiry(): void
    {
        $this->configCache(['duration' => 1]);

        $result = Cache::read('test', 'mongo_cache');
        $this->assertNull($result);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('other_test', $data, 'mongo_cache');
        $this->assertTrue($result);

        $this->expireStorageKey('cake_other_test');
        $result = Cache::read('other_test', 'mongo_cache');
        $this->assertNull($result);

        $this->configCache(['duration' => '+1 second']);

        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('other_test', $data, 'mongo_cache');
        $this->assertTrue($result);

        $this->expireStorageKey('cake_other_test');
        $result = Cache::read('other_test', 'mongo_cache');
        $this->assertNull($result);

        $result = Cache::read('other_test', 'mongo_cache');
        $this->assertNull($result);

        $this->configCache(['duration' => '+29 days']);
        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('long_expiry_test', $data, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::read('long_expiry_test', 'mongo_cache');
        $expecting = $data;
        $this->assertSame($expecting, $result);
    }

    /**
     * Expired entries report the default and are lazily purged; the key is
     * then free for `add()`.
     *
     * @return void
     */
    public function testExpiredEntryPurgeAndAdd(): void
    {
        $engine = Cache::pool('mongo_cache');
        $this->assertTrue($engine->set('expiring', 'old', 1));

        $this->expireStorageKey('cake_expiring');

        $this->assertSame('fallback', $engine->get('expiring', 'fallback'));

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $this->assertNull(
            $connection->getCollection($this->collection)->findOne(['_id' => 'cake_expiring']),
        );

        $this->assertTrue($engine->add('expiring', 'new'));
        $this->assertSame('new', $engine->get('expiring'));
    }

    /**
     * test set ttl parameter.
     *
     * @return void
     */
    public function testSetWithTtl(): void
    {
        $this->configCache(['duration' => 99]);
        $engine = Cache::pool('mongo_cache');
        $this->assertNull($engine->get('test'));

        $data = 'this is a test of the emergency broadcasting system';
        $this->assertTrue($engine->set('default_ttl', $data));
        $this->assertTrue($engine->set('int_ttl', $data, 1));
        $this->assertTrue($engine->set('interval_ttl', $data, new DateInterval('PT1S')));

        $this->expireStorageKey('cake_int_ttl');
        $this->expireStorageKey('cake_interval_ttl');
        $this->assertNull($engine->get('int_ttl'));
        $this->assertNull($engine->get('interval_ttl'));
        $this->assertSame($data, $engine->get('default_ttl'));
    }

    /**
     * testDeleteCache method.
     *
     * @return void
     */
    public function testDeleteCache(): void
    {
        $data = 'this is a test of the emergency broadcasting system';
        $result = Cache::write('delete_test', $data, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::delete('delete_test', 'mongo_cache');
        $this->assertTrue($result);
    }

    /**
     * testDecrement method.
     *
     * @return void
     */
    public function testDecrement(): void
    {
        Cache::delete('test_decrement', 'mongo_cache');
        $result = Cache::write('test_decrement', 5, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::decrement('test_decrement', 1, 'mongo_cache');
        $this->assertSame(4, $result);

        $result = Cache::read('test_decrement', 'mongo_cache');
        $this->assertSame(4, $result);

        $result = Cache::decrement('test_decrement', 2, 'mongo_cache');
        $this->assertSame(2, $result);

        $result = Cache::read('test_decrement', 'mongo_cache');
        $this->assertSame(2, $result);
    }

    /**
     * testIncrement method.
     *
     * @return void
     */
    public function testIncrement(): void
    {
        Cache::delete('test_increment', 'mongo_cache');
        $result = Cache::increment('test_increment', 1, 'mongo_cache');
        $this->assertSame(1, $result);

        $result = Cache::read('test_increment', 'mongo_cache');
        $this->assertSame(1, $result);

        $result = Cache::increment('test_increment', 2, 'mongo_cache');
        $this->assertSame(3, $result);

        $result = Cache::read('test_increment', 'mongo_cache');
        $this->assertSame(3, $result);
    }

    /**
     * testIncrementAfterWrite method.
     *
     * @return void
     */
    public function testIncrementAfterWrite(): void
    {
        Cache::delete('test_increment', 'mongo_cache');
        $result = Cache::write('test_increment', 1, 'mongo_cache');
        $this->assertTrue($result);

        $result = Cache::read('test_increment', 'mongo_cache');
        $this->assertSame(1, $result);

        $result = Cache::increment('test_increment', 2, 'mongo_cache');
        $this->assertSame(3, $result);

        $result = Cache::read('test_increment', 'mongo_cache');
        $this->assertSame(3, $result);
    }

    /**
     * Test that increment() and decrement() can live forever.
     *
     * @return void
     */
    public function testIncrementDecrementForever(): void
    {
        $this->configCache(['duration' => 0]);
        Cache::delete('test_increment', 'mongo_cache');
        Cache::delete('test_decrement', 'mongo_cache');

        $result = Cache::increment('test_increment', 1, 'mongo_cache');
        $this->assertSame(1, $result);

        $result = Cache::decrement('test_decrement', 1, 'mongo_cache');
        $this->assertSame(-1, $result);

        $this->assertSame(1, Cache::read('test_increment', 'mongo_cache'));
        $this->assertSame(-1, Cache::read('test_decrement', 'mongo_cache'));
    }

    /**
     * Test that increment and decrement set ttls.
     *
     * @return void
     */
    public function testIncrementDecrementExpiring(): void
    {
        $this->configCache(['duration' => 1]);
        Cache::delete('test_increment', 'mongo_cache');
        Cache::delete('test_decrement', 'mongo_cache');

        $this->assertSame(1, Cache::increment('test_increment', 1, 'mongo_cache'));
        $this->assertSame(-1, Cache::decrement('test_decrement', 1, 'mongo_cache'));

        $this->expireStorageKey('cake_test_increment');
        $this->expireStorageKey('cake_test_decrement');

        $this->assertNull(Cache::read('test_increment', 'mongo_cache'));
        $this->assertNull(Cache::read('test_decrement', 'mongo_cache'));
    }

    /**
     * Clearing is prefix-scoped: another prefix in the same collection survives.
     *
     * @return void
     */
    public function testClear(): void
    {
        Cache::setConfig('mongo_cache2', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'prefix' => 'cake2_',
            'duration' => 3600,
        ]);

        Cache::write('some_value', 'cache1', 'mongo_cache');
        $result = Cache::clear('mongo_cache');
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'mongo_cache'));

        Cache::write('some_value', 'cache2', 'mongo_cache2');
        $result = Cache::clear('mongo_cache');
        $this->assertTrue($result);
        $this->assertNull(Cache::read('some_value', 'mongo_cache'));
        $this->assertSame('cache2', Cache::read('some_value', 'mongo_cache2'));

        Cache::clear('mongo_cache2');
    }

    /**
     * test that a 0 duration can successfully write.
     *
     * @return void
     */
    public function testZeroDuration(): void
    {
        $this->configCache(['duration' => 0]);
        $result = Cache::write('test_key', 'written!', 'mongo_cache');

        $this->assertTrue($result);
        $result = Cache::read('test_key', 'mongo_cache');
        $this->assertSame('written!', $result);
    }

    /**
     * Tests that configuring groups for stored keys return the correct values when read/written.
     * Shows that altering the group value is equivalent to deleting all keys under the same
     * group.
     *
     * @return void
     */
    public function testGroupReadWrite(): void
    {
        Cache::setConfig('mongo_groups', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
            'prefix' => 'test_',
        ]);
        Cache::setConfig('mongo_helper', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'duration' => 3600,
            'prefix' => 'test_',
        ]);
        $this->assertTrue(Cache::write('test_groups', 'value', 'mongo_groups'));
        $this->assertSame('value', Cache::read('test_groups', 'mongo_groups'));

        Cache::increment('group_a', 1, 'mongo_helper');
        $this->assertNull(Cache::read('test_groups', 'mongo_groups'));
        $this->assertTrue(Cache::write('test_groups', 'value2', 'mongo_groups'));
        $this->assertSame('value2', Cache::read('test_groups', 'mongo_groups'));

        Cache::increment('group_b', 1, 'mongo_helper');
        $this->assertNull(Cache::read('test_groups', 'mongo_groups'));
        $this->assertTrue(Cache::write('test_groups', 'value3', 'mongo_groups'));
        $this->assertSame('value3', Cache::read('test_groups', 'mongo_groups'));
    }

    /**
     * Tests that deleting from a groups-enabled config is possible.
     *
     * @return void
     */
    public function testGroupDelete(): void
    {
        Cache::setConfig('mongo_groups', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
        ]);
        $this->assertTrue(Cache::write('test_groups', 'value', 'mongo_groups'));
        $this->assertSame('value', Cache::read('test_groups', 'mongo_groups'));
        $this->assertTrue(Cache::delete('test_groups', 'mongo_groups'));

        $this->assertNull(Cache::read('test_groups', 'mongo_groups'));
    }

    /**
     * Test clearing a cache group.
     *
     * @return void
     */
    public function testGroupClear(): void
    {
        Cache::setConfig('mongo_groups', [
            'className' => MongoCacheEngine::class,
            'connection' => 'test_mongo',
            'collection' => $this->collection,
            'duration' => 3600,
            'groups' => ['group_a', 'group_b'],
        ]);

        $this->assertTrue(Cache::write('test_groups', 'value', 'mongo_groups'));
        $this->assertTrue(Cache::clearGroup('group_a', 'mongo_groups'));
        $this->assertNull(Cache::read('test_groups', 'mongo_groups'));

        $this->assertTrue(Cache::write('test_groups', 'value2', 'mongo_groups'));
        $this->assertTrue(Cache::clearGroup('group_b', 'mongo_groups'));
        $this->assertNull(Cache::read('test_groups', 'mongo_groups'));
    }

    /**
     * Test add.
     *
     * @return void
     */
    public function testAdd(): void
    {
        Cache::delete('test_add_key', 'mongo_cache');

        $result = Cache::add('test_add_key', 'test data', 'mongo_cache');
        $this->assertTrue($result);

        $expected = 'test data';
        $result = Cache::read('test_add_key', 'mongo_cache');
        $this->assertSame($expected, $result);

        $result = Cache::add('test_add_key', 'test data 2', 'mongo_cache');
        $this->assertFalse($result);
    }

    /**
     * touch() extends the expiry of live keys and fails on missing keys.
     *
     * @return void
     */
    public function testTouch(): void
    {
        $engine = Cache::pool('mongo_cache');
        assert($engine instanceof MongoCacheEngine);

        $this->assertFalse($engine->touch('touch_key', 3600));

        $this->assertTrue($engine->set('touch_key', 'value', 1));
        $this->assertTrue($engine->touch('touch_key', 3600));

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $doc = $connection->getCollection($this->collection)->findOne(['_id' => 'cake_touch_key']);
        $this->assertNotNull($doc);
        $doc = (array)$doc;
        $this->assertInstanceOf(UTCDateTime::class, $doc['expires_at'] ?? null);
        assert($doc['expires_at'] instanceof UTCDateTime);
        $this->assertGreaterThan(time() + 3500, $doc['expires_at']->toDateTime()->getTimestamp());
        $this->assertSame('value', $engine->get('touch_key'));
    }

    /**
     * forever() stores a value readable far past the default duration.
     *
     * @return void
     */
    public function testForever(): void
    {
        $engine = Cache::pool('mongo_cache');
        assert($engine instanceof MongoCacheEngine);

        $this->assertTrue($engine->forever('forever_key', 'value'));
        $this->assertSame('value', $engine->get('forever_key'));

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $found = $connection->getCollection($this->collection)->findOne(['_id' => 'cake_forever_key']);
        $this->assertNotNull($found);
        $doc = (array)$found;
        $this->assertInstanceOf(UTCDateTime::class, $doc['expires_at'] ?? null);
        assert($doc['expires_at'] instanceof UTCDateTime);
        $this->assertGreaterThan(time() + 9 * 365 * 24 * 3600, $doc['expires_at']->toDateTime()->getTimestamp());
    }

    /**
     * createTTLIndex() creates only the `expires_at` TTL index.
     *
     * @return void
     */
    public function testCreateTTLIndex(): void
    {
        $engine = Cache::pool('mongo_cache');
        assert($engine instanceof MongoCacheEngine);
        $engine->createTTLIndex();

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $names = [];
        $expireAfter = [];
        foreach ($connection->getCollection($this->collection)->listIndexes() as $index) {
            $key = (array)$index['key'];
            if (($key['expires_at'] ?? null) == 1) {
                $names[] = $index['name'] ?? '';
                $expireAfter[] = $index['expireAfterSeconds'] ?? null;
            }
        }

        $this->assertNotEmpty($names);
        $this->assertContains(0, $expireAfter);
    }
}
