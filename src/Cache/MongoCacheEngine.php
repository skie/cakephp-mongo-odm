<?php
declare(strict_types=1);

namespace Crustum\Mongo\Cache;

use Cake\Cache\CacheEngine;
use Cake\Cache\Event\CacheAfterAddEvent;
use Cake\Cache\Event\CacheAfterDecrementEvent;
use Cake\Cache\Event\CacheAfterDeleteEvent;
use Cake\Cache\Event\CacheAfterGetEvent;
use Cake\Cache\Event\CacheAfterIncrementEvent;
use Cake\Cache\Event\CacheAfterSetEvent;
use Cake\Cache\Event\CacheBeforeAddEvent;
use Cake\Cache\Event\CacheBeforeDecrementEvent;
use Cake\Cache\Event\CacheBeforeDeleteEvent;
use Cake\Cache\Event\CacheBeforeGetEvent;
use Cake\Cache\Event\CacheBeforeIncrementEvent;
use Cake\Cache\Event\CacheBeforeSetEvent;
use Cake\Cache\Event\CacheClearedEvent;
use Cake\Cache\Event\CacheGroupClearEvent;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Crustum\Mongo\Database\Connection;
use DateInterval;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use Override;
use Throwable;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\lessThanOrEquals;

/**
 * MongoDB storage engine for cache.
 *
 * Ports `MongoDB\Laravel\Cache\MongoStore` onto `Cake\Cache\CacheEngine`
 * (class shape follows `Cake\Cache\Engine\RedisEngine`: `defaultConfig`,
 * `init()`, prefixed keys, event dispatch). Each cache item is a document
 * (`_id`, `value`, `expires_at`); numbers are stored raw so `$inc` works,
 * everything else is PHP-`serialize()`d.
 *
 * ### Configuration options:
 *
 * - `connection`: `Crustum\Mongo\Database\Connection` instance or
 *   `ConnectionManager` alias (default: `'mongo'`).
 * - `collection`: collection holding the cache documents (default: `'cache'`).
 * - `prefix`: prefix for all item keys (default: `'cake_'`).
 * - `duration`: default TTL in seconds (default: `3600`). `0` means
 *   "store for 10 years" (`forever()` semantics), mirroring the template.
 * - `groups`: list of group tags mixed into every key hash (default: `[]`).
 * - `lottery`: `[$chance, $total]` probability of pruning expired documents
 *   after a write (default: `[2, 100]`; `[0, 0]` disables).
 * - `ttlIndex`: create the `expires_at` TTL index during `init()`
 *   (default: `false`). Without the index expired documents are lazily
 *   purged on read, exactly like the template.
 * - `warnOnWriteFailures`: warn on write failures (default: `true`).
 *
 * Groups are version-stamped documents in the same collection
 * (`<prefix><group>` holding an integer), so `clearGroup()` is an atomic
 * `$inc` exactly like `RedisEngine`. Group-clear is lazy invalidation:
 * stale documents stay until they expire or the lottery prunes them.
 *
 * Object unserialization is NOT hardened (`unserialize()` without
 * `allowed_classes`); `RedisEngine.allowedClasses` parity is a follow-up.
 *
 * Cake 6 declares `$defaultConfig` / `$config` / `$eventClass` / `key()` /
 * `duration()`; the 5.4 runtime still uses the `$_`-prefixed members, so
 * `init()` bridges the defaults and method bodies use the runtime members.
 *
 * @inspired-by \Cake\Cache\Engine\RedisEngine
 * @template-for \MongoDB\Laravel\Cache\MongoStore
 */
class MongoCacheEngine extends CacheEngine
{
    /**
     * Ten years in seconds, used for `forever()` and zero durations.
     */
    protected const int FOREVER_SECONDS = 315360000;

    /**
     * Condition value types for key filters.
     *
     * Cache keys are arbitrary strings, while undescribed collections
     * resolve `_id` to `objectid` by decision. Explicit types therefore win
     * over the compiler type map: `_id` is pinned to `string` on every filter.
     *
     * @var array<string, string>
     */
    protected const array KEY_TYPES = ['_id' => 'string'];

    /**
     * The default config used unless overridden by runtime configuration.
     *
     * @var array<string, mixed>
     */
    protected array $defaultConfig = [
        'connection' => 'mongo',
        'collection' => 'cache',
        'prefix' => 'cake_',
        'duration' => 3600,
        'groups' => [],
        'lottery' => [2, 100],
        'ttlIndex' => false,
        'warnOnWriteFailures' => true,
    ];

    /**
     * Resolved Mongo connection.
     *
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Collection holding the cache documents.
     *
     * Only the name is stored: every operation goes through the Database
     * query layer (`updateQuery()` / `selectQuery()` / `deleteQuery()` /
     * `insertQuery()`), so no driver collection ever leaks.
     *
     * @var string
     */
    protected string $collectionName;

    /**
     * Initialize the cache engine.
     *
     * Resolves the `Crustum\Mongo\Database\Connection` (instance or
     * `ConnectionManager` alias) and selects the cache collection.
     *
     * @param array<string, mixed> $config Array of settings for the engine.
     * @return bool True if the engine has been successfully initialized, false if not.
     * @throws \InvalidArgumentException When `lottery` is not a `[$chance, $total]` integer pair.
     */
    #[Override]
    public function init(array $config = []): bool
    {
        $this->_defaultConfig = $this->defaultConfig;

        parent::init($config);

        foreach (['groups', 'lottery'] as $listKey) {
            if (array_key_exists($listKey, $config)) {
                $this->setConfig($listKey, $config[$listKey], false);
            }
        }

        $lottery = $this->getConfig('lottery');
        if (!is_array($lottery)) {
            throw new InvalidArgumentException(
                'Cache lottery must be a couple of integers [$chance, $total]' .
                ' where $chance <= $total. Example [2, 100]',
            );
        }

        $this->validateLottery($lottery);

        $connection = $this->getConfig('connection');
        if ($connection instanceof Connection) {
            $this->connection = $connection;
        } else {
            try {
                $resolved = ConnectionManager::get((string)$connection);
            } catch (Throwable) {
                return false;
            }

            if (!$resolved instanceof Connection) {
                return false;
            }

            $this->connection = $resolved;
        }

        $this->collectionName = (string)$this->getConfig('collection');

        if ($this->getConfig('ttlIndex')) {
            $this->createTTLIndex();
        }

        return true;
    }

    /**
     * Returns the resolved Mongo connection.
     *
     * @return \Crustum\Mongo\Database\Connection The Mongo connection.
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * Write data for key into cache.
     *
     * @param string $key Identifier for the data.
     * @param mixed $value Data to be cached.
     * @param \DateInterval|int|null $ttl Optional. The TTL value of this item.
     * @return bool True if the data was successfully cached, false on failure.
     */
    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $storageKey = $this->_key($key);
        $stored = $this->serialize($value);
        $duration = $this->duration($ttl);
        $this->_eventClass = CacheBeforeSetEvent::class;
        $this->dispatchEvent(CacheBeforeSetEvent::NAME, [
            'key' => $storageKey, 'value' => $stored, 'ttl' => $duration,
        ]);

        $result = $this->connection->updateQuery()
            ->update($this->collectionName)
            ->set([
                'value' => $stored,
                'expires_at' => $this->expiry($duration),
            ])
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->upsert()
            ->execute();
        $success = (int)$result > 0;

        $this->_eventClass = CacheAfterSetEvent::class;
        $this->dispatchEvent(CacheAfterSetEvent::NAME, [
            'key' => $storageKey, 'value' => $stored, 'success' => $success, 'ttl' => $duration,
        ]);

        if ($success) {
            $this->maybePrune();
        }

        return $success;
    }

    /**
     * Read a key from the cache.
     *
     * Expired documents are lazily purged and reported as a miss.
     *
     * @param string $key Identifier for the data.
     * @param mixed $default Default value to return if the key does not exist.
     * @return mixed The cached data, or the default if the data doesn't exist or has expired.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $storageKey = $this->_key($key);
        $this->_eventClass = CacheBeforeGetEvent::class;
        $this->dispatchEvent(CacheBeforeGetEvent::NAME, ['key' => $storageKey, 'default' => $default]);

        $this->_eventClass = CacheAfterGetEvent::class;

        $found = $this->connection
            ->selectQuery(['value', 'expires_at'], $this->collectionName)
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->limit(1)
            ->all()
            ->first();
        if (!is_array($found)) {
            $this->dispatchEvent(CacheAfterGetEvent::NAME, [
                'key' => $storageKey, 'value' => null, 'success' => false,
            ]);

            return $default;
        }

        $result = $found;

        $expiresAt = $result['expires_at'] ?? null;
        if (!$expiresAt instanceof UTCDateTime || $expiresAt <= $this->now()) {
            $this->connection->deleteQuery()
                ->delete($this->collectionName)
                ->where(['_id' => $storageKey, 'expires_at' => lessThanOrEquals($this->now())], self::KEY_TYPES)
                ->execute();
            $this->dispatchEvent(CacheAfterGetEvent::NAME, [
                'key' => $storageKey, 'value' => null, 'success' => false,
            ]);

            return $default;
        }

        $stored = $result['value'] ?? null;
        $data = $this->unserialize($stored);
        $this->dispatchEvent(CacheAfterGetEvent::NAME, [
            'key' => $storageKey, 'value' => $stored, 'success' => true,
        ]);

        return $data;
    }

    /**
     * Write data for key into cache if it doesn't exist already.
     *
     * Atomic: a single pipeline update with `$cond` on expiry takes over
     * missing or expired documents and leaves live ones untouched.
     *
     * @param string $key Identifier for the data.
     * @param mixed $value Data to be cached.
     * @return bool True if the data was successfully cached, false on failure.
     */
    #[Override]
    public function add(string $key, mixed $value): bool
    {
        $storageKey = $this->_key($key);
        $duration = (int)$this->getConfig('duration');
        $stored = $this->serialize($value);

        $this->_eventClass = CacheBeforeAddEvent::class;
        $this->dispatchEvent(CacheBeforeAddEvent::NAME, [
            'key' => $storageKey, 'value' => $value, 'ttl' => $duration,
        ]);

        $now = $this->now();
        $query = $this->connection->updateQuery()->update($this->collectionName);
        $func = $query->func();
        $isExpired = $func->lte('$expires_at', $now);
        $result = $query->pipeline([
            [
                '$set' => [
                    'value' => $func->cond($isExpired, $stored, '$value'),
                    'expires_at' => $func->cond($isExpired, $this->expiry($duration), '$expires_at'),
                ],
            ],
        ])
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->upsert()
            ->execute();
        $success = (int)$result > 0;

        $this->_eventClass = CacheAfterAddEvent::class;
        $this->dispatchEvent(CacheAfterAddEvent::NAME, [
            'key' => $storageKey, 'value' => $value, 'success' => $success, 'ttl' => $duration,
        ]);

        if ($success) {
            $this->maybePrune();
        }

        return $success;
    }

    /**
     * Increments the value of an integer cached key.
     *
     * Missing or expired keys are created at `$offset` (Redis parity); live
     * keys keep their expiry.
     *
     * @param string $key Identifier for the data.
     * @param int $offset How much to increment.
     * @return int|false New incremented value, false otherwise.
     */
    public function increment(string $key, int $offset = 1): int|false
    {
        $storageKey = $this->_key($key);
        $this->_eventClass = CacheBeforeIncrementEvent::class;
        $this->dispatchEvent(CacheBeforeIncrementEvent::NAME, ['key' => $storageKey, 'offset' => $offset]);

        $value = $this->adjust($storageKey, $offset);

        $this->_eventClass = CacheAfterIncrementEvent::class;
        $this->dispatchEvent(CacheAfterIncrementEvent::NAME, [
            'key' => $storageKey, 'offset' => $offset, 'success' => $value !== false, 'value' => $value,
        ]);

        return $value;
    }

    /**
     * Decrements the value of an integer cached key.
     *
     * Missing or expired keys are created at `-$offset` (Redis parity); live
     * keys keep their expiry.
     *
     * @param string $key Identifier for the data.
     * @param int $offset How much to subtract.
     * @return int|false New decremented value, false otherwise.
     */
    public function decrement(string $key, int $offset = 1): int|false
    {
        $storageKey = $this->_key($key);
        $this->_eventClass = CacheBeforeDecrementEvent::class;
        $this->dispatchEvent(CacheBeforeDecrementEvent::NAME, ['key' => $storageKey, 'offset' => $offset]);

        $value = $this->adjust($storageKey, -$offset);

        $this->_eventClass = CacheAfterDecrementEvent::class;
        $this->dispatchEvent(CacheAfterDecrementEvent::NAME, [
            'key' => $storageKey, 'offset' => $offset, 'success' => $value !== false, 'value' => $value,
        ]);

        return $value;
    }

    /**
     * Delete a key from the cache.
     *
     * @param string $key Identifier for the data.
     * @return bool True if the value was successfully deleted, false if it didn't exist.
     */
    public function delete(string $key): bool
    {
        $storageKey = $this->_key($key);
        $this->_eventClass = CacheBeforeDeleteEvent::class;
        $this->dispatchEvent(CacheBeforeDeleteEvent::NAME, ['key' => $storageKey]);

        $result = $this->connection->deleteQuery()
            ->delete($this->collectionName)
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->execute();
        $success = (int)$result > 0;

        $this->_eventClass = CacheAfterDeleteEvent::class;
        $this->dispatchEvent(CacheAfterDeleteEvent::NAME, ['key' => $storageKey, 'success' => $success]);

        return $success;
    }

    /**
     * Delete all keys from the cache.
     *
     * Prefix-scoped: only documents under this engine's `prefix` are removed,
     * never the whole collection.
     *
     * @return bool True if the cache was successfully cleared, false otherwise.
     */
    public function clear(): bool
    {
        $prefix = (string)$this->getConfig('prefix');
        $this->connection->deleteQuery()
            ->delete($this->collectionName)
            ->where(['_id' => ['$regex' => '^' . preg_quote($prefix, '/')]], self::KEY_TYPES)
            ->execute();
        $this->_eventClass = CacheClearedEvent::class;
        $this->dispatchEvent(CacheClearedEvent::NAME);

        return true;
    }

    /**
     * Returns the `group value` for each of the configured groups.
     *
     * Group versions are documents in the same collection
     * (`<prefix><group>` holding an integer); a missing version is
     * initialized to `1`, mirroring `RedisEngine`.
     *
     * @return array<string>
     */
    #[Override]
    public function groups(): array
    {
        $prefix = (string)$this->getConfig('prefix');
        $groups = (array)$this->getConfig('groups');

        $result = [];
        foreach ($groups as $group) {
            $group = (string)$group;
            $result[] = $group . $this->groupVersion($prefix . $group);
        }

        return $result;
    }

    /**
     * Increments the group value to simulate deletion of all keys under a group.
     *
     * Old values remain in storage until they expire; the bumped version
     * changes the key hash so subsequent reads miss.
     *
     * @param string $group Name of the group to be cleared.
     * @return bool Success.
     */
    public function clearGroup(string $group): bool
    {
        $this->connection->updateQuery()
            ->update($this->collectionName)
            ->increment('value')
            ->setOnInsert(['expires_at' => $this->expiry(self::FOREVER_SECONDS)])
            ->where(['_id' => $this->getConfig('prefix') . $group], self::KEY_TYPES)
            ->upsert()
            ->execute();
        $this->_eventClass = CacheGroupClearEvent::class;
        $this->dispatchEvent(CacheGroupClearEvent::NAME, ['group' => $group]);

        return true;
    }

    /**
     * Extend the expiration time of an item in the cache.
     *
     * Only unexpired items are touched; missing or expired keys return false.
     *
     * @param string $key Identifier for the data.
     * @param int $seconds New TTL in seconds.
     * @return bool True if the expiry was extended, false otherwise.
     */
    public function touch(string $key, int $seconds): bool
    {
        $result = $this->connection->updateQuery()
            ->update($this->collectionName)
            ->set(['expires_at' => $this->expiry($seconds)])
            ->where(['_id' => $this->_key($key), 'expires_at' => greaterThan($this->now())], self::KEY_TYPES)
            ->execute();

        return (int)$result > 0;
    }

    /**
     * Store an item in the cache indefinitely (10 years, template behavior).
     *
     * @param string $key Identifier for the data.
     * @param mixed $value Data to be cached.
     * @return bool True if the data was successfully cached, false on failure.
     */
    public function forever(string $key, mixed $value): bool
    {
        return $this->set($key, $value, self::FOREVER_SECONDS);
    }

    /**
     * Creates a TTL index that automatically deletes expired documents.
     *
     * Opt-in: without it expired documents are lazily purged on read.
     *
     * @return void
     */
    public function createTTLIndex(): void
    {
        $this->connection->getCollection($this->collectionName)->createIndex(
            ['expires_at' => 1],
            ['expireAfterSeconds' => 0],
        );
    }

    /**
     * Reads the stored version of a group, creating it at `1` when missing.
     *
     * A lost insert race (duplicate key) falls back to re-reading the
     * winner's document.
     *
     * @param string $storageKey Prefixed group storage key.
     * @return float|int The group version.
     */
    protected function groupVersion(string $storageKey): int|float
    {
        $version = $this->readGroupVersion($storageKey);
        if ($version !== null) {
            return $version;
        }

        try {
            $this->connection->insertQuery()
                ->into($this->collectionName)
                ->values([
                    '_id' => $storageKey,
                    'value' => 1,
                    'expires_at' => $this->expiry(self::FOREVER_SECONDS),
                ])
                ->execute();

            return 1;
        } catch (Throwable) {
            return $this->readGroupVersion($storageKey) ?? 1;
        }
    }

    /**
     * Reads the stored version of a group without creating it.
     *
     * @param string $storageKey Prefixed group storage key.
     * @return float|int|null The group version, null when the group is missing.
     */
    protected function readGroupVersion(string $storageKey): int|float|null
    {
        $doc = $this->connection
            ->selectQuery(['value'], $this->collectionName)
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->limit(1)
            ->all()
            ->first();
        if (!is_array($doc)) {
            return null;
        }

        $raw = $doc['value'] ?? 1;

        return is_int($raw) || is_float($raw) ? $raw : 1;
    }

    /**
     * Atomically adjusts a counter, creating it at `$offset` when missing or expired.
     *
     * A single pipeline update with `$cond` on expiry keeps the
     * increment race-free; live documents keep their expiry.
     *
     * @param string $storageKey Prefixed storage key.
     * @param int $offset Signed amount to add.
     * @return int|false New value, false when the stored value is not numeric.
     */
    protected function adjust(string $storageKey, int $offset): int|false
    {
        $duration = (int)$this->getConfig('duration');
        $now = $this->now();
        $query = $this->connection->updateQuery()->update($this->collectionName);
        $func = $query->func();
        $isExpired = $func->lte('$expires_at', $now);
        $query->pipeline([
            [
                '$set' => [
                    'value' => $func->cond($isExpired, $offset, $func->add('$value', $offset)),
                    'expires_at' => $func->cond($isExpired, $this->expiry($duration), '$expires_at'),
                ],
            ],
        ])
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->upsert()
            ->execute();

        $doc = $this->connection
            ->selectQuery(['value'], $this->collectionName)
            ->where(['_id' => $storageKey], self::KEY_TYPES)
            ->limit(1)
            ->all()
            ->first();
        if (!is_array($doc)) {
            return false;
        }

        $value = $doc['value'] ?? null;
        if (!is_int($value) && !is_float($value)) {
            return false;
        }

        return (int)$value;
    }

    /**
     * Validates the `[$chance, $total]` lottery pair.
     *
     * @param array<array-key, mixed> $lottery Lottery pair to validate.
     * @return void
     * @throws \InvalidArgumentException When the pair is not integers with `$chance <= $total`.
     */
    protected function validateLottery(array $lottery): void
    {
        $chance = $lottery[0] ?? null;
        $total = $lottery[1] ?? null;
        if (!is_int($chance) || !is_int($total) || $chance > $total) {
            throw new InvalidArgumentException(
                'Cache lottery must be a couple of integers [$chance, $total]' .
                ' where $chance <= $total. Example [2, 100]',
            );
        }
    }

    /**
     * Probabilistically prunes expired documents after a write.
     *
     * @return void
     */
    protected function maybePrune(): void
    {
        $lottery = $this->getConfig('lottery');
        if (!is_array($lottery)) {
            return;
        }

        $chance = (int)($lottery[0] ?? 0);
        $total = (int)($lottery[1] ?? 0);
        if ($chance > 0 && $total > 0 && random_int(1, $total) <= $chance) {
            $this->connection->deleteQuery()
                ->delete($this->collectionName)
                ->where(['expires_at' => lessThanOrEquals($this->now())])
                ->execute();
        }
    }

    /**
     * Serialize value for storage.
     *
     * Numbers stay raw so they can be incremented; everything else is
     * PHP-`serialize()`d, verbatim from the template.
     *
     * @param mixed $value Value to serialize.
     * @return string|float|int Stored representation.
     */
    protected function serialize(mixed $value): string|int|float
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return serialize($value);
    }

    /**
     * Unserialize a stored value.
     *
     * Non-strings (raw numbers) pass through untouched.
     *
     * @param mixed $value Stored representation.
     * @return mixed The restored value.
     */
    protected function unserialize(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return unserialize($value);
    }

    /**
     * Builds the `expires_at` timestamp `$seconds` in the future.
     *
     * Non-positive durations mean "effectively forever" (10 years).
     *
     * @param int $seconds TTL in seconds.
     * @return \MongoDB\BSON\UTCDateTime Expiry timestamp.
     */
    protected function expiry(int $seconds): UTCDateTime
    {
        if ($seconds <= 0) {
            $seconds = self::FOREVER_SECONDS;
        }

        return new UTCDateTime(DateTime::now()->addSeconds($seconds));
    }

    /**
     * Returns the current time as a BSON date.
     *
     * @return \MongoDB\BSON\UTCDateTime Current time.
     */
    protected function now(): UTCDateTime
    {
        return new UTCDateTime(DateTime::now());
    }
}
