# Mongo Cache Engine

`Crustum\Mongo\Cache\MongoCacheEngine` is a `Cake\Cache\CacheEngine`
(PSR-16) that stores cache items as MongoDB documents (`_id`, `value`,
`expires_at`). The per-operation primitives are ported from
`MongoDB\Laravel\Cache\MongoStore`; the class shape (config, prefixed keys,
events) follows `Cake\Cache\Engine\RedisEngine`.

## Configuration

```php
use Crustum\Mongo\Cache\MongoCacheEngine;

Cache::setConfig('mongo_cache', [
    'className' => MongoCacheEngine::class,
    'connection' => 'mongo',      // Crustum\Mongo\Database\Connection instance or alias
    'collection' => 'cache',      // collection holding the documents
    'prefix' => 'cake_',
    'duration' => 3600,           // default TTL in seconds; 0 = ~10 years
    'groups' => [],               // group tags mixed into the key hash
    'lottery' => [2, 100],        // expired-document prune chance per write
    'ttlIndex' => false,          // create the expires_at TTL index on init
]);
```

## Expiry and the TTL index

Every write stores `expires_at` (`UTCDateTime`). Expired documents are
lazily purged on read. Pass `'ttlIndex' => true` — or call
`$engine->createTTLIndex()` — to let the server delete them via a TTL index
(`expires_at`, `expireAfterSeconds: 0`).

## Groups

Group versions are integer documents in the same collection
(`<prefix><group>`), bumped atomically by `clearGroup()`. Clearing a group
is lazy invalidation (same as `RedisEngine`): stale documents keep their
old hash and miss on read until they expire or the lottery prunes them.

## Serialization

Integers and floats are stored raw so `increment()`/`decrement()` work via
`$inc`; everything else is PHP-`serialize()`d. Object unserialization is
not hardened — `RedisEngine.allowedClasses` parity is a follow-up.

## Extra API (no Cake counterpart)

- `touch($key, $seconds)` — extend the expiry of a live entry.
- `forever($key, $value)` — store for 10 years.
- `createTTLIndex()` — opt-in server-side expiry (see above).
