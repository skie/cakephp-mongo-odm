<?php
declare(strict_types=1);

namespace Crustum\Mongo\Lock;

use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\Lock\AcquiredLock;
use Cake\Lock\LockEngine;
use Crustum\Mongo\Database\Connection;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use Override;
use Throwable;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\greaterThanOrEquals;
use function Crustum\Mongo\Database\Expression\lessThanOrEquals;

/**
 * MongoDB-based lock engine.
 *
 * Ports `MongoDB\Laravel\Cache\MongoLock` onto `Cake\Lock\LockEngine`
 * (class shape follows `Cake\Lock\Engine\RedisLockEngine`: `defaultConfig`,
 * `init()`, `AcquiredLock` construction, owner-guarded release/refresh).
 * Each lock is a document (`_id`, `owner`, `expires_at`); acquisition is a
 * single pipeline `findOneAndUpdate` upsert with `$cond`, so takeover of
 * missing, expired, or same-token documents is atomic.
 *
 * `refresh()`, `isLocked()`, and `acquireBlocking()` have no Laravel
 * counterpart: `acquireBlocking()` is inherited from `LockEngine`, while
 * `refresh()` / `isLocked()` translate the Redis Lua check-and-expire
 * pattern into owner-guarded updates.
 *
 * ### Configuration options:
 *
 * - `connection`: `Crustum\Mongo\Database\Connection` instance or
 *   `ConnectionManager` alias (default: `'mongo'`).
 * - `collection`: collection holding the lock documents
 *   (default: `'cache_locks'`).
 * - `prefix`: prefix for all lock keys (default: `'lock_'`).
 * - `ttl`: default lock TTL in seconds (default: `300`).
 * - `lottery`: `[$chance, $total]` probability of pruning expired locks
 *   after an acquisition attempt (default: `[2, 100]`; `[0, 0]` disables).
 * - `ttlIndex`: create the `expires_at` TTL index during `init()`
 *   (default: `false`). Without the index expired locks linger until the
 *   lottery prunes them or a takeover overwrites them.
 *
 * Cake 6 declares `$defaultConfig`; the 5.4 runtime trait reads
 * `$_defaultConfig`, so `init()` bridges the defaults (`key()` and
 * `generateToken()` kept their names across versions and need no bridge).
 *
 * @inspired-by \Cake\Lock\Engine\RedisLockEngine
 * @template-for \MongoDB\Laravel\Cache\MongoLock
 */
class MongoLockEngine extends LockEngine
{
    /**
     * Condition value types for key filters.
     *
     * Lock keys are arbitrary strings, while undescribed collections
     * resolve `_id` to `objectid` by decision. Explicit types therefore win
     * over the compiler type map: `_id` is pinned to `string` on every filter.
     *
     * @var array<string, string>
     */
    protected const array KEY_TYPES = ['_id' => 'string'];

    /**
     * The default configuration.
     *
     * @var array<string, mixed>
     */
    protected array $defaultConfig = [
        'connection' => 'mongo',
        'collection' => 'cache_locks',
        'prefix' => 'lock_',
        'ttl' => 300,
        'lottery' => [2, 100],
        'ttlIndex' => false,
    ];

    /**
     * Resolved Mongo connection.
     *
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Collection holding the lock documents.
     *
     * Only the name is stored: every operation goes through the Database
     * query layer (`updateQuery()` / `selectQuery()` / `deleteQuery()`), so
     * no driver collection ever leaks.
     *
     * @var string
     */
    protected string $collectionName;

    /**
     * Initialize the lock engine.
     *
     * Resolves the `Crustum\Mongo\Database\Connection` (instance or
     * `ConnectionManager` alias) and selects the lock collection.
     *
     * @param array<string, mixed> $config Configuration options.
     * @return bool True if initialization was successful, false if not.
     * @throws \InvalidArgumentException When `lottery` is not a `[$chance, $total]` integer pair.
     */
    #[Override]
    public function init(array $config = []): bool
    {
        $this->_defaultConfig = $this->defaultConfig;

        parent::init($config);

        if (array_key_exists('lottery', $config)) {
            $this->setConfig('lottery', $config['lottery'], false);
        }

        $lottery = $this->getConfig('lottery');
        if (!is_array($lottery)) {
            throw new InvalidArgumentException(
                'Lock lottery must be a couple of integers [$chance, $total]' .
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
     * Acquire a lock for the given resource.
     *
     * The lock is taken over when the document is missing, expired, or
     * already owned by the generated token; otherwise the current owner
     * keeps it and `null` is returned. The takeover is a single atomic
     * pipeline update; ownership is verified with a follow-up read.
     *
     * @param string $resource The resource identifier to lock.
     * @param int $ttl Time-to-live in seconds.
     * @return \Cake\Lock\AcquiredLock|null Returns an AcquiredLock on success, null on failure.
     */
    public function acquire(string $resource, int $ttl = 300): ?AcquiredLock
    {
        if ($ttl < 1) {
            return null;
        }

        $key = $this->key($resource);
        $token = $this->generateToken();
        $now = $this->now();

        $query = $this->connection->updateQuery()->update($this->collectionName);
        $func = $query->func();
        $takeover = $func->or([
            $func->lte('$expires_at', $now),
            $func->eq('$owner', $token),
        ]);
        $written = $query->pipeline([
            [
                '$set' => [
                    'owner' => $func->cond($takeover, $token, '$owner'),
                    'expires_at' => $func->cond($takeover, $this->expiry($ttl), '$expires_at'),
                ],
            ],
        ])
            ->where(['_id' => $key], self::KEY_TYPES)
            ->upsert()
            ->execute();

        $this->maybePrune();

        if ((int)$written === 0) {
            return null;
        }

        $doc = $this->connection
            ->selectQuery(['owner'], $this->collectionName)
            ->where(['_id' => $key], self::KEY_TYPES)
            ->limit(1)
            ->all()
            ->first();
        if (!is_array($doc) || ($doc['owner'] ?? null) !== $token) {
            return null;
        }

        return new AcquiredLock($resource, $token, $ttl, microtime(true), $this);
    }

    /**
     * Release a lock.
     *
     * Only the lock owner can release the lock (owner-guarded delete).
     *
     * @param \Cake\Lock\AcquiredLock $lock The lock instance to release.
     * @return bool True if the lock was released, false otherwise.
     */
    public function release(AcquiredLock $lock): bool
    {
        $result = $this->connection->deleteQuery()
            ->delete($this->collectionName)
            ->where([
                '_id' => $this->key($lock->getResource()),
                'owner' => $lock->getToken(),
            ], self::KEY_TYPES)
            ->execute();

        return (int)$result > 0;
    }

    /**
     * Check if a resource is currently locked.
     *
     * @param string $resource The resource identifier to check.
     * @return bool True if the resource is locked, false otherwise.
     */
    public function isLocked(string $resource): bool
    {
        $doc = $this->connection
            ->selectQuery(['_id'], $this->collectionName)
            ->where(['_id' => $this->key($resource), 'expires_at' => greaterThanOrEquals($this->now())], self::KEY_TYPES)
            ->limit(1)
            ->all()
            ->first();

        return is_array($doc);
    }

    /**
     * Refresh a lock's TTL.
     *
     * Owner-guarded expiry extension (translated from the Redis Lua
     * check-and-expire); returns false when the lock is not owned or
     * already expired.
     *
     * @param \Cake\Lock\AcquiredLock $lock The lock instance to refresh.
     * @param int|null $ttl New TTL in seconds. If null, uses the original TTL.
     * @return bool True if the lock was refreshed, false otherwise.
     */
    public function refresh(AcquiredLock $lock, ?int $ttl = null): bool
    {
        $ttl ??= $lock->getTtl();
        if ($ttl < 1) {
            return false;
        }

        $result = $this->connection->updateQuery()
            ->update($this->collectionName)
            ->set(['expires_at' => $this->expiry($ttl)])
            ->where([
                '_id' => $this->key($lock->getResource()),
                'owner' => $lock->getToken(),
                'expires_at' => greaterThan($this->now()),
            ], self::KEY_TYPES)
            ->execute();

        return (int)$result > 0;
    }

    /**
     * Force release a lock without ownership verification.
     *
     * @param string $resource The resource identifier to force release.
     * @return bool True if the lock was released, false otherwise.
     */
    public function forceRelease(string $resource): bool
    {
        $this->connection->deleteQuery()
            ->delete($this->collectionName)
            ->where(['_id' => $this->key($resource)], self::KEY_TYPES)
            ->execute();

        return true;
    }

    /**
     * Creates a TTL index that automatically deletes expired locks.
     *
     * Opt-in: without it expired locks linger until the lottery prunes them
     * or a takeover overwrites them.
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
                'Lock lottery must be a couple of integers [$chance, $total]' .
                ' where $chance <= $total. Example [2, 100]',
            );
        }
    }

    /**
     * Probabilistically prunes expired locks after an acquisition attempt.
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
     * Builds the `expires_at` timestamp `$seconds` in the future.
     *
     * @param int $seconds TTL in seconds.
     * @return \MongoDB\BSON\UTCDateTime Expiry timestamp.
     */
    protected function expiry(int $seconds): UTCDateTime
    {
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
