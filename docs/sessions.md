# Mongo Session Handler

`Crustum\Mongo\Http\Session\MongoSessionHandler` is a
`SessionHandlerInterface` that stores PHP sessions as MongoDB documents.
It is a line-by-line port of `Cake\Http\Session\DatabaseSession` onto
the ODM layer (`Table` → `BaseCollection`, `TableLocator` →
`CollectionLocator`).

## Shared-contract shape (cake-way strict)

The collection is a cross-app contract (multiserver Cake farms, Moodle):
field semantics are identical to the core `sessions` table, with only the
primary-key name forced to `_id` by MongoDB itself.

| Core (`sessions` table) | Mongo (sessions documents) |
|---|---|
| `id` char(40) | `_id` string |
| `data` blob | `data` string (raw session bytes) |
| `expires` int unixtime | `expires` int unixtime |

No `Binary` wrapping, no date fields, no TTL index: any consumer speaking
cake-way reads the collection unchanged. The handler is stateless (no
local cache), so N app servers can share one collection.

## Configuration

```php
use Crustum\Mongo\Http\Session\MongoSessionHandler;

// Session defaults, database engine with the Mongo handler:
Configure::write('Session', [
    'defaults' => 'database',
    'handler' => [
        'engine' => MongoSessionHandler::class,
        // 'model' => 'CustomSessions',  // custom ODM collection alias
    ],
]);
```

Without a `model` the handler uses the `Sessions` collection alias
(`sessions` collection, fallback class).

## Expiry

`read()` filters expired documents server-side (`expires >= time()`), so
a session past its timeout reads as `''` without waiting for `gc()` —
the only deliberate deviation from core, which relies on `gc()` alone.
`write()` returns `false` on an empty id; `destroy()` always returns
`true`.

## Schema note

An undescribed collection resolves `_id` to `objectid` in the live
`describe()` map, which rejects arbitrary session ids. The handler
therefore forces `_id` to `string` on the fallback collection — in memory
plus a minimal persisted `$jsonSchema` validator (`_id` string only).
`data`/`expires` stay undescribed on purpose (plain values pass through
exactly like SQL). A custom `model` collection keeps its own schema but
must describe `_id` as `string` itself.

## Extra API (no Cake counterpart)

- `getCollection()` — the resolved ODM sessions collection.
