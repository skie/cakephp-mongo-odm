# Mongo Lock Engine

`Crustum\Mongo\Lock\MongoLockEngine` is a `Cake\Lock\LockEngine` that stores
locks as MongoDB documents (`_id`, `owner`, `expires_at`). Acquisition is a
single pipeline `findOneAndUpdate` upsert with `$cond`, so takeover of a
missing, expired, or same-token document is atomic. The atomics are ported
from `MongoDB\Laravel\Cache\MongoLock`; the class shape follows
`Cake\Lock\Engine\RedisLockEngine`.

## Configuration

```php
use Crustum\Mongo\Lock\MongoLockEngine;

$engine = new MongoLockEngine();
$engine->init([
    'connection' => 'mongo',      // Crustum\Mongo\Database\Connection instance or alias
    'collection' => 'cache_locks',
    'prefix' => 'lock_',
    'ttl' => 300,                 // default lock TTL in seconds
    'lottery' => [2, 100],        // expired-lock prune chance per acquire
    'ttlIndex' => false,          // create the expires_at TTL index on init
]);
```

## API mapping

| Cake (`LockInterface`) | Mongo implementation |
|---|---|
| `acquire($resource, $ttl)` | pipeline upsert takeover → `AcquiredLock` with `generateToken()`; `null` on contention or non-positive TTL |
| `release($lock)` | owner-guarded `deleteOne` |
| `isLocked($resource)` | unexpired-document existence check |
| `refresh($lock, $ttl)` | owner-guarded `expires_at` extension; `false` when not owner or expired (no Laravel counterpart) |
| `forceRelease($resource)` | unguarded `deleteOne`, always `true` (Redis parity) |
| `acquireBlocking(...)` | inherited from `LockEngine` |

## Expiry and the TTL index

Expired locks are taken over on the next `acquire()` and pruned by the
lottery (`deleteMany` on `expires_at`). Pass `'ttlIndex' => true` — or call
`$engine->createTTLIndex()` — to let the server delete them via a TTL index
(`expires_at`, `expireAfterSeconds: 0`).
