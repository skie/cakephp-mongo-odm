# Doc 57 — Mongo session handler — implementation record

**Date**: 2026-09-06
**Status**: DONE — WS-A + WS-B green (9 tests), `phpstan` + `phpcs` clean

## Delivered

- `crustum/src/Http/Session/MongoSessionHandler.php`
  (`Crustum\Mongo\Http\Session`, `implements SessionHandlerInterface`) —
  1-1 port of cake60 `DatabaseSession` onto `BaseCollection` via
  `CollectionLocator`.
- `crustum/tests/TestCase/Http/Session/MongoSessionHandlerTest.php`
  (9 tests: 7 ported + expired-read + plain-string payload).
- `crustum/docs/sessions.md` (+ index link), `crustum/CHANGELOG.md` entry.

## Decisions (deviations from the plan, all deliberate)

1. **Cake-way strict document shape** (`_id` string, `data` string,
   `expires` int unixtime): the collection is a shared cross-app
   contract (multiserver farms, Moodle), so no `Binary` wrapping, no
   date fields, no TTL index (TTL requires a BSON date). Only the
   primary-key name differs from core (`id` → `_id`, forced by MongoDB).
   An earlier revision used `data` Binary + `expires_at` date and was
   reverted for interop.
2. **Locator option is `collection`, not `table`** (core passes
   `['table' => 'sessions', ...]`). The ODM `CollectionLocator` only
   understands `collection`; `table` would be silently ignored.
3. **Expiry filter on `read`** (`expires >= time()`): core relies on
   `gc()` alone and serves stale sessions until it runs. One predicate,
   pinned by `testReadExpiredReturnsEmpty`.
4. **Live `describe()` wins over repository schema for casting.** Query
   casting uses the compiler type map fed by `applySchemaTypes()` (live
   DB describe), where undescribed `_id` defaults to `objectid`. An
   in-memory `setSchemaFromArray()` alone does NOT fix `save`/`get`/
   `deleteAll` on string ids (`foo` throws in `exists()` inside
   `processSave`). The handler therefore also persists a minimal
   `$jsonSchema` validator (`_id` string only; `data`/`expires` left
   unconstrained) on the fallback collection (create or `collMod`,
   guarded by a live re-describe that also replaces the legacy
   binData/date validator from the earlier revision). A custom `model`
   collection keeps its schema (and must describe `_id` as string).
5. **ODM values cross `newEntity()`** (plain string/int — nothing to
   convert, exactly like SQL).
6. **`instanceof` + `UnexpectedValueException` instead of `assert()`**
   for locator results: `CollectionLocator::get()` returns
   `RepositoryInterface`, phpstan flags the assert as always-true.
7. Test asserts the raw driver payload is a plain string (cake-way
   readability for non-PHP consumers).

## Open / follow-ups

- None. Custom-`model` collections with ObjectId `_id` remain unsupported
  by design (session ids are PHP strings).
