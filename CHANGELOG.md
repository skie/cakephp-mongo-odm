# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

### Added
- **Correlated EXISTS / IN filters** — `Database\Query\SelectQuery::whereExists()` / `whereNotExists()` (general) plus `whereInQuery()` / `whereNotInQuery()` (single-equality alias), inherited by the ODM query: the subquery is scoped with plain `where()` before the call and the correlation is an `outerRef()` marker inside its filter (array spelling `['author_id' => outerRef('_id')]` or fluent `equalFields('author_id', outerRef('_id'))`), so there is no KV map and no builder closure. Compiles to a `$lookup` semi-join (`let` + pipeline capped with `$limit: 1`, temp-emptiness `$match`, `$unset`): no `$unwind`, no duplicates, server-side (no value list on the wire). A leading `join()` run is spliced to the head of the inner pipeline, so junction hops filter `BelongsToMany` links duplicate-free (unlike `matching()`); nested semi-joins and `contain()`/`matching()` on the subquery throw. Loud guards: subquery with no marker, `limit`/`skip`/`sort`/projection/grouping/later pipeline stages, cross-database input (names the `pluck()` + `whereInList()` two-step), and `SelectQuery`-as-`where()` values. `count()` over such queries aggregates through the pipeline. Suites `tests/TestCase/Database/Query/SelectQueryExistsTest.php` (24 compile/guard tests) + `tests/TestCase/ODM/Query/SelectQueryExistsTest.php` (12 end-to-end tests). Docs: `docs/ODM/query-builder.md` ("Correlated EXISTS / IN Filters").
- **Mongo cache engine** — `Cache\MongoCacheEngine` (`extends Cake\Cache\CacheEngine`) on `Crustum\Mongo\Database\Connection`: document-per-item storage (`_id`/`value`/`expires_at`), atomic `add()` via pipeline `$cond` takeover, `$inc` increment/decrement that create missing keys (Redis parity), prefix-scoped `clear()`, version-document groups with `clearGroup()` lazy invalidation, `touch()`/`forever()`/`createTTLIndex()` extras, lottery pruning of expired documents; suite `tests/TestCase/Cache/MongoCacheEngineTest.php` (34 tests incl. the `EngineEventsTrait` event contract). Docs: `docs/cache.md`.
- **Mongo lock engine** — `Lock\MongoLockEngine` (`extends Cake\Lock\LockEngine`): atomic pipeline-upsert `acquire()` with missing/expired/same-token takeover, owner-guarded `release()`/`refresh()`, `isLocked()`/`forceRelease()`, inherited `acquireBlocking()`, `createTTLIndex()` opt-in, lottery pruning; suite `tests/TestCase/Lock/MongoLockEngineTest.php` (18 tests). Docs: `docs/locks.md`.
- **Aggregation stages long tail** — 11 new `Database\Aggregation\Stage` classes with `AggregationBuilder` + `Stage` fluent registration and per-stage `getExpression()` tests (Stage suite: 181 pass): `Documents` (`$documents`), `SearchMeta` (`$searchMeta`), `ChangeStream`, `CurrentOp`, `PlanCacheStats`, `ChangeStreamSplitLargeEvent`, `ListLocalSessions`, `ListSessions`, `ListSampledQueries`, `ListSearchIndexes`, `ShardedDataDistribution`.
- **Atlas Search sugar** — `Database\Aggregation\SearchSpec` static factories (`text`/`phrase`/`compound`/`range`/`wildcard`, shapes per mongodb-pipeline-builder), `SearchMetaHelper` collectors (`facet`/`count`/`stringFacet`/`numberFacet`/`dateFacet`/`combine`), `Search::operator()` ergonomic entry (raw-array path untouched); tests: `SearchSpecTest` (9) + 2 `SearchMetaTest` additions (Aggregation suite: 212 pass).
- **Operator catalog** — 97 explicit `FunctionsBuilder` methods (trigonometry/bitwise/set/data-size/array/string/date/conditional-type/accumulator/custom) with `@since` version floors, object wire-forms per mongodb-pipeline-builder, `__call()` untouched; `QueryCompiler::GROUP_ACCUMULATORS` extended (`$median`/`$top(N)`/`$bottom(N)`/`$covariance*`); tests: `FunctionsBuilderTest` 28 pass + `QueryCompilerTest` 40 pass. No `//` section comments in src.
- **Build-time pipeline validation** — `ValidStageList` (43 operators) + `NonDuplicableStageList` allow-lists, 12 shape-only `StageValidators`, `Pipeline::compile()` aggregated pass throwing `PipelineException` (stage index + message, `RawStage` skips payload checks but not whitelist), `QueryCompiler` head rule extended to `$vectorSearch`/`$changeStream`; tests: `PipelineTest` 7 new + 2 head-stage additions (Aggregation 219 + Query 233 pass).
- **Facet pagination** — `Database\Query\SelectQuery::paginate($perPage, $page)` compiles to a single `$facet` stage (`docs` + `count` branches, prior stages duplicated into both, `(page-1)*perPage` skip) with guards mirroring the reference builder (second call, skip/limit/count conflict, page size, interpolated page number); `Database\ResultSet::totalElements()/totalPages()` unwrap the facet shape (empty count → 0, non-facet shapes → `InvalidArgumentException`), `ODM\ResultSet` delegates without duplicated logic; tests: `SelectQueryPaginateTest` (28, incl. live round trip) + paging additions to both `ResultSetTest` suites.
- **Validation coverage top-up** — pipeline-level cases for every payload validator (`$addFields`/`$project`/`$set` empties, `$bucket`/`$bucketAuto` shapes, `$collStats` positive, `$count` blank/dotted, all `$facet` branches, `$geoNear`/`$lookup` positives and equality halves, `$match`/`$sort` positives, `$geoNear`/`$merge` duplicates, falsy gate, multi-error aggregation, whitelist-negative, `Stage #N` prefix) plus a direct `StageValidatorsTest` shape table per validator; pins: `|` facet separator, quoted `$sort` rendering, empty pipeline compiling to `[]`, raw stages staying subject to the known-name check (top level and nested in `$facet`).
- **Single-query paginator** — `Datasource\Paging\FacetPaginator` (default per-page + max-limit clamp, query cloned before use, one `$facet` round-trip, `PageOutOfBoundsException` past the last page, empty collection → empty first page) returning cake `PaginatedResultSet` (`totalCount`/`pageCount`/`currentPage`/`perPage`, `hasPrevPage`/`hasNextPage`, `pagingParams`), so view helpers keep working with a single aggregation instead of `NumericPaginator`'s items+count queries; 11 tests. No `final` classes (framework rule).
- **Atlas connection support** — `Database\MongoDsn` dependency-free parser/builder (`mongodb://` single/multi-host + `mongodb+srv://`, which Cake's DSN parser rejects); `MongoDriver::buildDsn()` renders decomposed `hosts` list + `options` as query string so Atlas replica sets work through `ConnectionManager::setConfig()`; `docs/ODM/database-basics.md` gains a "Connecting to MongoDB Atlas" section; tests: `MongoDsnTest` (7) + `MongoDriverTest` multi-host case (27 pass).
- **Atlas Search Explorator engine** — `Explorator\AtlasSearchEngine` (port of `mongodb/laravel-mongodb` `ScoutEngine` onto the Explorator `Engine` contract): pipelines built only via the Database aggregation layer (`AggregationBuilder` + `SearchSpec` + `SearchMetaHelper`), `where`/`whereIn`/`whereNotIn` mapped to `equals`/`in` filters, `_score` sort validation, separate index collection guard, default search index name `explorator`; `SearchSpec::equals()`/`in()` added. Tests: `AtlasSearchEngineTest` (30, mock-only) + Atlas-gated `AtlasSearchEngineIntegrationTest` (9: basic/where/whereIn/paginate/keys/hydrate/score-sort/delete/same-namespace) on SQL-backed `TestApp` fixtures (`ExploratorUsers`/`ExploratorCustomKeys`/`ExploratorSameNamespaces` + `explorator_*` schema) mirroring `laravel-mongodb/tests/Scout/Models/`. Live-test finding: `equals`/`in` on strings need an explicit `token` field mapping — pure `dynamic:true` never matches.
- **Mongo session handler** — `Http\Session\MongoSessionHandler` (`implements SessionHandlerInterface`, 1-1 port of `Cake\Http\Session\DatabaseSession` onto the ODM layer: `Table` → `BaseCollection`, `TableLocator` → `CollectionLocator`, `unhydratedFind/newEntity+save/deleteAll` verbatim): cake-way strict documents (`_id` string id, `data` string payload, `expires` int unixtime — the shared cross-app contract: multiserver farms, Moodle), `''`-on-miss/`false`-on-empty-id/always-true-destroy contracts, expiry filter on read; fallback collection forces `_id` to `string` (in-memory schema plus a minimal persisted `$jsonSchema` validator, since the live `describe()` map defaults undescribed `_id` to `objectid`); suite `tests/TestCase/Http/Session/MongoSessionHandlerTest.php` (9 tests: 7 ported + expired-read + plain-string payload). Docs: `docs/sessions.md`.
- **Mongo Ignis MCP tools** — `Ignis\Mcp\Tools\MongoDatabaseSchema` (collections: driver `type`/count/`options` + validator-derived `fields` via `describe()->typeMap()` — the same types the ODM builds on — + indexes from `Index` value objects; 20s cache with uncached fallback) and `Ignis\Mcp\Tools\MongoDatabaseQuery` (read-only MQL: `aggregate`/`count`/`distinct`/`find` allow-list, recursive `$facet`/`$lookup`/`$unionWith` write-stage rejection, 100-level/1000-stage caps); wire names `mongo-database-schema`/`mongo-database-query` never collide with the Ignis builtins; default connection `mongo` like the rest of the plugin; empty `{}` documents normalized to BSON objects at document positions (`cursor`/`filter`/`query`/stage bodies, valid empty arrays untouched); `MongoPlugin::registerMcpTools()` merges into `Ignis.mcp.tools.include` (append-only, Panifex-compatible slot). Suites `tests/TestCase/Ignis/Mcp/` (mock guard matrix + live round trip on `test_mongo`).
- **Embedded `idField` + auto-id** — `ODM\Association\Embedded` gained configurable `getIdField()/setIdField()` (default `_id`, `idField` option, JsonField/Laravel parity): `getEmbeddedId()` reads the identity field, `saveChild()` auto-generates an `ObjectId` on insert and writes it back onto the child entity (EmbedOne + EmbedMany), positional `$` update/delete match on the identity field; suite `tests/TestCase/ODM/Association/EmbeddedIdFieldTest.php` (10 tests: default/option-forward/null-reset, `ObjectId`-cast unit, EmbedMany auto-id write-back, custom-uid update, sibling-untouched, EmbedOne default + custom, append back-compat).
- **Embedded `saveStrategy`** — `ODM\Association\Embedded` gained `SAVE_APPEND`/`SAVE_REPLACE` consts + `getSaveStrategy()/setSaveStrategy()` (same member shape as `HasMany`/`BelongsToMany`, default `replace`, `saveStrategy` option): `replace` updates the identity-matched element in place, `append` (EmbedMany only) pushes a duplicate even with a carried identity, `EmbedOne` ignores the strategy; suite `tests/TestCase/ODM/Association/EmbeddedSaveStrategyTest.php` (7 tests: default/option-forward/invalid-throws, replace-in-place, append-duplicate, append auto-id, EmbedOne-ignores).
- **Embedded identity-keyed delete** — `ODM\Association\Embedded::deleteChild()` pulls by the configured identity field (`getIdField()`, default `_id`); no-identity fallback (in-memory value-equality) and `clearEmbedded()` (`[]` for many / unset for one) unchanged; suite `tests/TestCase/ODM/Association/EmbeddedDeleteTest.php` (5 tests: custom-uid removes only matched, no-id value-equality fallback, EmbedOne unsets, clear pins).
- **Embedded nested routing** — `ODM\Association\Embedded` with no new public API: protected `getParentAssociation()/isNested()/getNestedPath()` (`addresses.options` hierarchy via the `embeddedParent` chain, the parent passed explicitly since associations are collection-level) + `saveNested()/deleteNested()/clearNested()/persistParent()/refreshChild()`; nested `saveChild/deleteChild/clearEmbedded` merge into the parent in-memory value and write top-down to the root document (refresh is always replace, an intermediate-level `append` strategy never duplicates); suite `tests/TestCase/ODM/Association/EmbeddedNestedTest.php` (8 tests: single/nested path, 3-level back-pointer, nested push/update/delete/clear through root, nested EmbedOne).
- **Embedded in-memory `associate`/`dissociate`** — write-free counterparts of `saveChild`/`deleteChild`: `associate()` sets `EmbedOne` whole / merges `EmbedMany` by identity (replace-or-append + auto-id), sets the back-pointer and dirty; `dissociate()` clears the field (`EmbedOne`) / removes by identity, instance, or value (`EmbedMany`, `array_values`); shared protected `listItemId()/mergeChildIntoList()/removeChildFromList()` are reused by the nested branches; suite `tests/TestCase/ODM/Association/EmbeddedAssociateTest.php` (8 tests: append/replace-in-place, no-write, single-save persist, one-set, dissociate by id/instance/one-clear). The `getUpdateValues` reference static was skipped deliberately: no consumer, nested writes use whole-element refresh.
- **Embedded projected-read pattern** — the blessed pagination pattern for heavy embed lists, documented in `docs/ODM/associations.md` ("Projected reads over heavy embed lists"): skip `contain()`, narrow `select()` (include `_id`), plain `save()` of the projected document is safe — an absent embed property is never dirty, so the dirty gate skips it; never hand-edit the embed list of a projected document (a dirty embed is written as a whole tree). Documents the implicit `_id => 0` server exclusion: any projection not mentioning the primary key yields an unsavable document (also under exclude-style `select(['field' => 0])`). Proof suite `tests/TestCase/ODM/Association/EmbeddedSelectExclusionTest.php` (4 tests: exclude-style absence, include-style absence, byte-identical embeds after projected save, missing-PK trap).
- **Embedded never-save guards** — query-level `SelectQuery::readOnly(bool = true)` / `isReadOnly()` (Doctrine `Query::setReadOnly()` parity): documents hydrated from a read-only query are marked via the new `Document::markReadOnly()` / `isReadOnly()` (root documents only, shallow), and persistence into them throws `InvalidArgumentException` — `BaseCollection::save()` for the root, `Embedded::saveChild()`/`deleteChild()`/`clearEmbedded()` for child-scoped writes; deleting the whole stored document stays allowed (it never relies on in-memory completeness). Association-level `notSaved` option on `embedOne()`/`embedMany()` (+ `Embedded::setNotSaved()`/`isNotSaved()`, Doctrine `notSaved` parity): the property hydrates normally but never persists — insert data and the update dirty loop skip it, the root-save gate returns early, child-scoped writes are no-ops (in-memory mutations stay in memory). Defaults unchanged (readOnly off, notSaved false); nested-chain writes (`refreshChild`/`saveNested`/`deleteNested`/`persistParent`) and cascadeDelete are not guarded. Suites `tests/TestCase/ODM/Association/EmbeddedReadOnlyTest.php` (3 tests) + `EmbeddedNotSavedTest.php` (4 tests). Docs: `docs/ODM/associations.md`.
- **Embedded root-save `saveStrategy`** — a dirty `embedMany` list at root save now honors the association `saveStrategy`: `replace` (default, unchanged) writes the stored array whole via the update dirty loop; `append` routes the write to the new `Embedded::saveAssociated()` override (mirrors the `HasMany::saveAssociated()` `append` contract): reads the stored list (type-aware `find`, hydration off), identity-merges the in-memory elements (identity match → in-place update, no identity → auto-`ObjectId` + append), keeps stored elements missing from the in-memory list, issues one whole-array `$set`, and writes nothing when the merged list is strictly equal to the stored list. `BaseCollection::update()` skips `append`-strategy embed properties (new `embeddedAppendProperties()`); `EmbedOne` ignores the strategy (whole-field set either way); new documents persist lists on insert; guards honored inside `saveAssociated()` (`notSaved` no-op, read-only parent throws). Suite `tests/TestCase/ODM/Association/EmbeddedRootSaveStrategyTest.php` (7 tests: append keeps unmentioned elements, identity-matched in-place update, replace drops, replace + empty list clears, append + empty list writes nothing, clean-property dirty gate, EmbedOne ignored). Docs: `docs/ODM/associations.md`.
- **Bounded embed preview** — `SelectQuery::selectSlice(string $field, int $limit, int $skip = 0)` and `SelectQuery::selectElemMatch(string $field, array $conditions)`: the composite projection `{_id: 1, field: {$slice: [skip, limit]}|$elemMatch}` puts exactly the identity plus the partial list on the document; pair with `contain()` for embedded hydration (without it the property stays a raw array — hydration is contain-gated, never automatic), non-embedded fields are a plain passthrough. Projection specs are built by the Database layer (`QueryBuilder::sliceProjection()` returning a traversable `Expression\SliceProjectionExpression` for the find-projection `$slice` form — not the aggregation-expression `FunctionsBuilder::slice()`; `QueryBuilder::elemMatch()` for `$elemMatch`) — ODM holds no raw wire syntax. The query is marked read-only — `save()` throws for a sliced document (the Doctrine partial-list warning as enforced behavior); `readOnly(false)` chained after opts into a whole-list replace save. `$elemMatch` with no match leaves the property absent. Compiler: `hasComputedProjection()` gained the `FIND_PROJECTION_OPERATORS` allow-list (`$slice`/`$elemMatch`) so these find-projection operators stay on the find() path instead of compiling as aggregation `$project` expressions; `ResultSet::applySelectClause()` keeps array-valued projection entries explicitly (was an accidental PHP array→int cast). Suite `tests/TestCase/ODM/Association/EmbeddedSliceTest.php` (7 tests: bounded hydrated list with back-pointer, skip offset, `$elemMatch` match/no-match, save throws without opt-in + storage untouched, opt-in save writes whole, raw array without `contain()`). Docs: `docs/ODM/associations.md`.
- **Embedded contain filtering** — `contain()` with a `where()` closure on an `EmbedMany` trims the list server-side: `Embedded::buildPipeline()` appends an `$addFields` stage with `$filter` (cond from the shared `ArrayFilterExpressionTrait::buildItemFilter()`, same operator surface as find filters), parents are never filtered (Cake parity — `matching()` filters parents, and leaves the property absent without `contain()`), a cond with no match yields `[]` (present-empty, unlike `$elemMatch`), and saving a trimmed list follows the association `saveStrategy` (`replace` rewrites whole, `append` merges). Known limit: `matching()` on the same alias as a conditional `contain()` is shadowed (pre-existing dispatch order — contain claims the pipeline path first). Suite `tests/TestCase/ODM/Association/EmbeddedFilterContainTest.php` (6 tests). Docs: `docs/ODM/associations.md`.
- 16 new explicit `FunctionsBuilder` methods with `@since` floors: `firstN`/`lastN`/`minN`/`maxN` (5.2, dual group/array), window family `rank`/`denseRank`/`documentNumber` (+`rowNumber` alias kept), public `shift()` (`lag`/`lead` sugar keep current behavior, sign convention documented), `derivative`/`integral`/`expMovingAvg` (5.0, `periods|alpha` weighting, rejects empty), `linearFill` (5.3), `locf` (5.2), `unsetField` (5.0, `$$ROOT` default), `tsSecond`/`tsIncrement` (5.1); `QueryCompiler::GROUP_ACCUMULATORS` extended with the four N-accumulators. Suite `tests/TestCase/Database/FunctionsBuilderTest.php`.
- **Mongo PHPStan extension** — ODM static analysis bundled in the package (`extension.neon`/`rules.neon` + `src/PHPStan/`, own `crustum:` parameter block with `appNamespace`): `CollectionLocator::get`/`fetchCollection` narrowing to `*Collection`, `get/newDocument*/findOrCreate` (+ `newEntity*` aliases) narrowing to the `Document` class, first-arg propagation through `patchDocument/save*/deleteMany*`, `Association::find()` narrowing to `SelectQuery<TargetDocument>` (via the new `@template T` on `ODM\Association` + intersection→generic phpDoc resolver), `find('list')->toArray()` list shapes, magic `findBy*` on collections/associations, and rules for association/behavior existence plus association/find/get option types (incl. `EmbedOne`/`EmbedMany` options; `AssociationCollection::load()` arg positions). No `Document` array-access twin (upstream `DisallowEntityArrayAccessRule` already covers `EntityInterface`). Enable with `includes: vendor/crustum/cakephp-mongo-odm/extension.neon` (manual include — the package type is `cakephp-plugin`, so `extension-installer` does not auto-wire). Suites `tests/TestCase/PHPStan/` (13 tests: registry/trait/plugin units, 5 `RuleTestCase` suites, `TypeInferenceTestCase` narrowing with 7 asserts).
- **Behavior method proxy, 6.0 semantics on 5.x runtime** — `ODM\Behavior::implementedMethods()` is now opt-in (`true` for the reflection-derived map, array map, `[]` disables; previously always-on): alias keys and method names are normalized lowercase and the map is memoized on first read. `ODM\BehaviorRegistry` gained `hasMethod()`, duplicate-method `LogicException`, and `call(string, array)`; unload cleanup of the method map was already in place. `BaseCollection::__call()` proxies behavior methods before dynamic finders, `validationMethodExists()` consults behaviors, and the new duck-typed `BaseCollection::resolveRuleProvider()` returns `[$behavior, $method]` matched case-insensitively against alias keys. `Collection.buildValidator` now fires before `validation{Name}()`, so listeners can register providers first. Suites `tests/TestCase/ODM/BehaviorTest.php` (23, incl. normalize/memoize/verify) + `BehaviorRegistryTest.php` (25, incl. duplicate/aliasing/call/unload) + 8 new `BaseCollectionTest` cases (call/aliased/numeric/opt-out/remove, behavior validator, buildValidator provider, rule-provider resolution). `Test3Behavior` test double drops its `implementedMethods()` stub; `ValidationBehavior` double gains `customValidationRule()`.
- **6.0 Document typed properties (C1.1–C1.3)** — `ODM\Document` runs on the Cake 6 `EntityTrait` shape (`$new`/`$dynamicFields`, raw-value hydration when `setter=false`, dirty/original reads via `getRawValue()`): `embeddedParent`/`readOnly` are blocked from field routing via a `getReflectionProperty()` override (a stored `readOnly`/`embeddedParent` key stays ordinary data while the accessors keep working on the real property). `ODM\Mapping\DocumentSchemaReader` derives schema from declared properties alongside class-level `#[Field]` (property level wins on conflict): native reflection type inferred per the `DtoSchemaReader` table (`objectid`/`integer`/`float`/`boolean`/`string`/`collection`/`date`/`decimal128`/`enum`/`raw`, nullable from the signature widened by `#[Field(nullable: true)]`), trait storage and infrastructure props never become fields, derivation reads no values so property hooks never fire. Suites `tests/TestCase/ODM/DocumentWithPropsTest.php` (95 tests: typed `ObjectId $_id`, nullable vs uninitialized `has()`, hook bypass on hydration, dirty tracking through hooks, restricted-prop protection) + `tests/TestCase/ODM/Mapping/DocumentSchemaReaderTest.php` (7 tests) with the `TestApp\Model\Document\DocumentWithProps` fixture. `bake documents` output (class-level `#[Field]`) stays valid.
- **Migration engine re-architecture** — the Mongo migration layer is rebuilt on value objects and a pure plan compiler instead of string payloads: `Db\FieldDefinition` / `Db\IndexDefinition` / `Db\CollectionMetadata` / `Db\ViewDefinition` (unknown types and option keys throw, no silent defaults), `CollectionAlter` plan nodes with fixed execution order (creates → renames → alters → views → drops), and record-time pre-image capture so `Plan::execute()` performs no schema reads. Rollback replays stored snapshots (previous validator, field/index definitions, dropped-collection validator+indexes) and throws `IrreversibleMigrationException` when no pre-image exists. `RecordingAdapter` stores `Action` objects with `getInvertedCommands()` for preview; new reversible nodes `ChangeField` / `RenameField` / `CreateView` / `DropView`; `Collection` gains `rename` / `changeField` / `renameField` / `getField(s)` / `hasIndex` / `hasValidator` / `getValidator` / `save` / `truncate` plus loud `BadMethodCallException` stubs for SQL-only calls; adapter reads (`getValidator` / `getIndexes` / `hasValidator` / `hasIndex` / `getSchemaTableName` / `cleanupMissing` / `renameField` / `createView` / `dropView`) across `AdapterInterface`, `CakeMongoAdapter`, `AdapterWrapper`, `FakeAdapter`; `AdapterFactory` (`mongo` / `record` / `timed`); `BaseSeed` fixes (anonymous `getName()` prefix, 4-arg `insertOrUpdate()` guard, `pluginSplit` in `runCall()`, fake-seed persistence); `Manager` fixes (anonymous `markMigrated`, rollback date normalization, `cleanupMissingMigrations()` wired to `status --cleanup`, unified-ledger docs); `Migrator` sibling awareness (`connection|plugin` grouping); `Directional` / `Reversible` marker interfaces; `PendingMigrationsMiddleware` (debug-gated 503 with `mongo migrations migrate` guidance, `?skip-middleware-check` bypass); `SchemaDiff` hardening (index key+options compare, key-order-insensitive validator compare); `DiffCommand --dry-run` / `--allow-drops` gate (forwarded by `bake mongo_migration_diff`); `ColumnParser :index` / `:index:NAME` spelling; `PhpArrayPrinter` null rendering. Intentional divergences from `cakephp/migrations` (not bugs): named migration classes only (no anonymous style, no `--style` option), `insertOrUpdate($collection, $data, $filter)` with no `$updateColumns` / `$conflictColumns` (legacy 4-arg calls throw), no `status --all` multi-plugin summary, no `getCommand()` stub on the `Migrations` facade, default connection `mongo` (DSN strings rejected fail-fast), `MongoMigrations` / `MongoSeeds` folders, `schema-dump-mongo.lock` instead of `schema.lock`, baked diffs carry an empty `down()` by design, and `migrate` / `rollback` have no `--dry-run` (preview belongs to `diff --dry-run`). Docs: `docs/ODM/migrations/` gains `guides/writing-migrations`, `guides/seeding`, `advanced/integration-and-deployment`; all pages updated to the Mongo reality (reversibility matrix, diff consent flags, `--fake` semantics, `mongo` connection default).
- **Framework validator creation and rule-provider contract** — `BaseCollection` implements the framework `RuleProviderResolverInterface` with the current signature; the local `createValidator()` override is removed in favor of the framework trait, which wires the `collection` validation provider and fires the build-validator event before `validation{Name}()`; behavior-provided rules resolve case-insensitively through alias keys end to end. Tests: 3 new `BaseCollectionTest` cases (direct, case-insensitive, aliased).

### Fixed
- **Count keeps connection role** — the fast `countDocuments()` path in `ODM\Query\SelectQuery::performCount()` always used the write driver, ignoring `useReadRole()` (pipeline and counter paths already inherited the role via `clone`). It now picks the driver from `getConnectionRole()`, the Mongo analog of upstream `ac3e348f58` (which fixed the wrapping-query path in SQL). Tests: `SelectQueryTest::testCountUsesConnectionRole` (4 cases: simple/group/matching/counter, plus default/write-role guards).
- **`where(Expression)` keeps BSON scalars**, `Database\QueryBuilder::where()` merged expression conditions through a `sql()` JSON round-trip that degraded `ObjectId`/`UTCDateTime` to extended-JSON arrays (silent no-match). It now uses `getConditions()` directly for `MongoExpressionInterface` (the same trust the lower `QueryCompiler::where()` already has); foreign expressions keep the `sql()` fallback. Test: `QueryBuilderTest::testWhereExpressionPreservesBsonScalars`.
- **Matching + contain on the same alias no longer share a pipeline key** — a `matching()` lookup on a contained path now uses a distinct `$lookup.as` (`__matching_<property>`, `__matching_join_<property>` for the BTM junction; previously only BTM had this, and only for in-pipeline contains). Producers (`HasMany`, `BelongsTo`, `HasOne`, `BelongsToMany`) honor `lookupAlias` for `$lookup.as`/`$unwind`/`$match`/condition prefixes, and nested matching prefixes follow the parent alias. `ResultSet` consumes matching rows via `matchingField()` (already alias-aware) and skips externally loaded associations instead of hydrating stale stored fields. Row-shape violations now throw `UnexpectedValueException` naming the repository and key instead of hydrating garbage or raising a bare `TypeError` deep in `getColumnType()`. Embedded matching stays filter-only (`$elemMatch`): the stored list is stripped from the row with no `_matchingData` entry. Tests: `TranslateBehavior*` deep-matching suites (incl. a new shape assertion in `testDeepMatchingDoesNotCreateAssociationProperty`), `EmbeddedFilterContainTest`, `SelectQueryTest::testLeftJoinWithAndContainOnOptionalAssociation`; full suite green (3530 tests).
- **BelongsToMany junction mirrored association** — removed the dead `'source'` option from the generated target-side `belongsToMany()` call (no association code reads it; source is already the calling collection) and widened `BelongsToMany::$targetForeignKey` (+ getter/setter) to `string|array|false|null`, mirroring the base `Association::$foreignKey` cake60 `false`-disables semantics — the mirrored call propagates `getForeignKey()`, which can return `false`. Found by the new `mongo.addAssociationWithValidOption` rules.
- **mpb v5.1.0 wire shapes** — `FunctionsBuilder::getField()`/`jsonValue()` without input now render the bare `{ $getField: field }` shorthand (implicit `$$CURRENT`); `setField()` defaults missing `input` to `$$ROOT` (its docblock already promised this); the old `{ field }`-without-`input` document is server-rejected (MongoDB 8.0-verified upstream). Tests: `testJsonValue`/`testGetField` updated.
- **`ListSessions` undeprecated** — `Stage\ListSessions` docblock reworded (must run on `config.system.sessions`, distinct from in-memory `$listLocalSessions`); no runtime change, we never emitted a deprecation warning.
- **Nested BelongsToMany `$lookup` nesting** — a BTM contained under an in-pipeline parent wrote its results to the document root instead of under the parent property. The pipeline now uses the shared contained-lookup pattern (temporary root alias via `containedLookupAlias()` + `nestContainedLookup()` move, same as HasOne/BelongsTo): read side already honored `lookupPrefix`, write side (`$lookup.as`, conditions `$filter`, finder `$filter`, `$sortArray`, fields `$map`) follows the temporary alias. Matching and explicit-alias paths unchanged. Suite `tests/TestCase/ODM/Association/NestedEagerLoadRegressionTest.php` (3 tests: nested matching isolation, limited nested contain, narrowed-fields sort order).
- **Contain-level sort target for BelongsToMany** — `contain(['Tags' => ['sort' => ...]])` sorted the root documents instead of the loaded array. Non-matching contain sort now feeds the `$sortArray` path (contain wins over association `setSort()`); matching keeps its root sort.
- **Sort-before-project for narrowing projections** — `Association::applyPipelineOptions()` runs `$sort` before `$project` when a plain sort key is absent from (or excluded by) the projection, so ordering survives field narrowing without polluting document shape. Computed-alias sorts keep project-then-sort; matching untouched.
- **EagerLoader matching builder isolation** — shared matching options no longer inherit `queryBuilder`, so a nested target builder cannot leak its conditions onto parent associations.
- **`concatStrings()` coercion + DSN database encoding** — new `FunctionsBuilder::concatStrings()` applies `$toString` to int/float/bool operands (raw `$concat` still strict, documented); `MongoDsn` decodes the database name on `parse` and encodes on `build` (`my%20db` round-trips). Tests: `testConcatStrings`, `testEncodedCredentialsAndDatabase`, `testCountThenAllWithContainCycle` (count→fetch with a queryBuilder cycle; no src change needed — no unbuffered mode, cursors don't block).
- **SQL-only field options rejected** — `Field::setAttributes()`/`fromAttributes()` throw a dedicated error for `charset`/`unsigned`/`collate`/`engine` instead of silently dropping them (fail-loud for MySQL-ported definitions). Tests: `testSetAttributesRejectsSqlOnlyOptions`, `testFromAttributesRejectsSqlOnlyOptions`.
- **`$sort` `$meta` tightening** — a `$meta` sort value must now be a non-empty value (`['$meta' => '']`/`null` rejected), matching the server requirement for a non-empty string.
- **`$bucketAuto` buckets type** — `buckets` must be an integer (`'5'`/`1.5` rejected); the message already promises a 32-bit integer.
- **`$facet` branch shape** — a facet output must hold a sub-pipeline list; an assoc document branch is now rejected instead of passing validation.
- **Gates green (`composer check`)** — cs/rector autofixes (`QueryExpression`, `FunctionsBuilder`, `ResultSetTest`); phpstan: `Database\ResultSet` constructor now binds `iterable<TKey, TValue>` (was widened to `array-key/mixed`, broke template binding), `Documents` constructor accepts general `array<array-key, …>` so `array_values()` reindex is meaningful.
- **`ODM\Query\UnhydratedSelectQuery` ported test suite** — `tests/TestCase/ODM/Query/UnhydratedSelectQueryTest.php` (9 tests): `unhydratedFind()` type contract, `first()`/`firstOrFail()` array/exception paths, `all()` iteration shape, `contain()` interop, hydration re-enable, finder receiving the unhydrated query, injected `QueryFactory` honoring, and the fresh-query finder guard.
- **`ODM\Behavior\Translate\EmbedStrategy`** — translations stored inline in the
  source document under the `_translations` embedded field (keyed by locale), so
  no second collection / `$lookup` / association is needed. Same top-level
  behavior API as the shadow strategy: active-locale merge on read, dirty root
  fields folded into the active locale on save, `find('translations')`,
  `onlyTranslated`/`filterByCurrentLocale`, `allowEmptyTranslations`, and
  translated fields filterable/orderable by dotted paths
  (`_translations.deu.title`). Row mapper hydrates locales into Documents
  (hidden from `toArray()`) so patching preserves existing translations. Tests:
  `TranslateBehaviorEmbedTest` extends the EAV base (68 pass / 1 skip) with a
  dedicated `articles_embed` fixture/schema.
- **`ODM\Behavior\TreeBehavior` — Ancestry Array pattern (no MPTT)** — stores
  `parent_id` + `ancestors[]` (plus optional `level`/`sort`), so subtrees are a
  single multikey lookup instead of `lft`/`rght` bookkeeping. Same top-level
  surface as cake's `TreeBehavior`: `path`/`children`/`treeList` finders,
  `childCount()`/`getLevel()`/`moveUp()`/`moveDown()`/`removeFromTree()`/
  `recover()`, `Collection.beforeSave`/`Collection.beforeDelete` maintenance,
  plus `scope`/`cascadeCallbacks` config. Ported test suite (27 tests) in
  `tests/TestCase/ODM/Behavior/TreeBehaviorTest.php`; the `NumberTrees`/
  `MenuLinkTrees` fixtures and `schema_mongo.php` gained `ancestors`/`sort`.
- `ODM\Association::attachTo()` — in-pipeline (lookup) association attach, the
  ODM analog of cake60 `Association::attachTo()`; registers the association on
  the query eager loader so `$lookup` stages build and results nest.
- **`#[Embedded]` attribute** — `ODM\Attribute\Embedded` marks a
  Document as embedded inside a parent (`many`/`key`/`localKey`), with
  `Embedded::read()` reflection. `Collection::embedOne()/embedMany()` now derive
  `localKey` from the attribute automatically.
- **Migrations layer alignment** — reference structure parity:
  unified-ledger journal (`plugin` column + `(version, plugin)` unique index,
  analog of `cake_migrations`), engine namespace realignment
  (`Migration\Migration\`, `Util\Util\`), adapter under `Db/Adapter`,
  `Db\Plan`+`Db\Action` engine with conflict resolution, seed execution log
  `_seeds` (analog of `cake_seeds`), `seed_status`/`seed_reset`/`upgrade`
  commands, `bake mongo_migration_simple`, and the adapter wrapper hierarchy
  (`WrapperInterface`/`AdapterWrapper`/`TimedOutputAdapter`,
  `RecordingAdapter extends AdapterWrapper`).
- **Embedded bake** — `SchemaFields` detects nested validator shapes
  (`array` + `items.properties` → embedMany, `object` + `properties` →
  embedOne); `bake document`/`bake mongo_model` emit `#[Embedded]` on the parent
  and generate the embedded Document class; `bake collection`/`bake mongo_model`
  emit `embedOne()`/`embedMany(['documentClass' => ...])`. Plain arrays/hashes
  stay `TYPE_COLLECTION`/`TYPE_HASH`.
- **Migration `addField()` nested options** — `Db\Collection::addField()`
  carries `items`/`properties`/`enum` into the validator field definition via
  `Db\Plan\Plan::validatorFor()`, so migrations can declare embedded shapes
  without hand-writing `setValidator()`.
- **Parent-column references in matching pipelines** — `Association::prefixMatchConditions()` no longer prefixes `$expr`/`$nor`/`$not` operator keys with the property path; field paths inside expression positions resolve against the pipeline document (source alias → root bare field, target fields → property-prefixed), and HasOne/BelongsTo lookup sub-pipelines bind parent-column references to `let` variables (`parent_*`) instead of leaving them dangling (missing → null). `LinkConstraint::countLinks()` is back to cake parity (`$source->find()->matching(...)`). `Association::conditionsForDocument()` materializes association conditions and evaluates condition subqueries against the source document (first-row scalar, `ObjectId`-cast like pipeline match values). `Database\Query::from()` accepts the cake alias form. Un-skips `LinkConstraint::testConditionsReferencingParentColumnWithMustNotBeLinkedIsNotLinked` (M8), `LinkConstraint::testDisabledForeignKeyAndSubQueryConditions*` (L F32/F33, tests adapted per rung 1: `id` to `_id`) and `SelectQuery::testRepeatedAssociationAliases#1 ('lookup')` (M10, green with no additional changes); new query-level detectors `SelectQueryTest::testMatchingEqualFieldsParentColumn`/`testMatchingNotEqParentColumn`/`testMatchingOrGroupParentColumn` green.

### Tests
- Ported the reference `migrations` tests into `tests/TestCase/Migration/`:
  engine core (Config/Util/ColumnParser/Manager/Environment/facade), Mongo adapter journal + seed log + plugin isolation,
  `Db\Plan` conflict resolution, `Db\Collection` round-trips, SchemaDiff/Dumper,
  seed status/reset/upgrade commands, and `MigratorTest` against a dedicated
  `test_migrator` database. All collections are `mig_*`-namespaced and cleaned
  symmetrically so the shared `test_mongo_db` is never polluted.
- Ported the reference `bake` + `migrations` bake command tests into
  `tests/TestCase/Command/` (enum 4, document 7, mongo_model 28, association
  detection 6, fixture 4, controller 11, template 13, test 7, collection 4,
  bake mongo_migration 6, bake mongo_seed 5, bake snapshot 2, bake diff 3,
  embedded bake 9 = **111 tests**) with a dedicated `TestApp\BakeTestApplication`
  console harness.
  Bake output only ever lands in the throwaway test app
  (`tests/test_app/TestApp/`) with fresh unique names + tearDown cleanup; the
  fixture/test commands (whose paths resolve to the real plugin `tests/` dirs)
  are covered by pure method tests so the real suite is never written into. The migration *engine* is not exercised. Run with
  `php vendor/bin/phpunit tests/TestCase/Command`.
- Rewrote `BelongsToTest::testAttachTo*` to the ODM shape (assert the `$lookup`
  pipeline, not SQL `clause('join')`/`clause('select')`); added
  `testAttachToEndToEnd`. SQL-only cases (multi-column primary keys, target
  `beforeFind`) marked skip.
- Aligned `BehaviorRegistryTest` event-listener counts with cake6 (the
  collection no longer subscribes to its own conventional hooks) and ported
  `CollectionImplementedEventsTest` (cake6 `TableImplementedEventsTest`).
- `tools/port-test.php`: now rewrites `TableEventsTrait` → `CollectionEventsTrait`,
  all `Model.*` event names, and drops same-namespace base-test imports.

### Fixed
- **Cake 6 bake-test isolation** — two suites passed on 5.x only via leaked
  process state (Cake 6 `TestCase` snapshots/restores the plugin collection,
  and Bake 4 made `$connection` typed): `BakeSimpleMigrationCommandTest`
  now loads the `Bake` plugin in `setUp()` (its `Plugin::isLoaded('Bake')`
  guard is real), and `MongoTemplateCommandTest::testGetContent` sets
  `$command->connection = 'mongo'` (established suite pattern) plus loads
  `Bake` for the `Bake.default` layout render. Both green in isolation.
- **BTM target translate in contain pipelines** —
  `BelongsToMany::buildPipeline()` dropped the surrogate's `targetPipeline`
  (the Translate shadow-collection `$lookup` from `beforeFind`), so embedded
  tags stayed untranslated while `BelongsTo` worked. The EagerLoader BTM
  branch now merges the surrogate config (pipeline stages only — merging the
  whole surrogate filter broke finder conditions, see
  `testReplaceLinksFinderCondition`) and the target `$lookup` applies them,
  mirroring `BelongsTo`. Red-green proven by
  `TranslateBehaviorShadowTableTest::testFindWithBTMAssociations`.
- **Through-junction translate + reciprocal hydration** — junction `$lookup`
  rows get the junction surrogate's translation stages
  (`junctionTargetPipeline()`), so the junction `rowMapper` merges translated
  fields; `ResultSet` BTM hydration additionally populates the reciprocal
  `special_tags` list on each tag for explicit-`through` associations (plain
  junctions keep `_joinData` only, cake parity). Red-green proven by
  `TranslateBehaviorTestBase::testFindSingleLocaleBelongsToMany`.
- **Nested matching under externally-loaded parents** —
  a `matching()` inside a contain builder
  (`contain(['Articles' => fn($q) => $q->matching('Tags'), ...])`)
  was attached to the root pipeline with a dangling prefix (the outer
  `$lookup` was never emitted; `Articles` loads externally), so the main
  query returned nothing. Nested matching now stays off the root pipeline
  when the parent lookup is missing (the external parent query owns it via
  its own `queryBuilder`), the contain child is no longer overwritten by the
  grafted matching child (`#matching` key), the external loader no longer
  double-registers the graft, and builder-produced surrogates get
  `triggerBeforeFind` (their `beforeFind` never fired, so Translate stages
  were missing). Matching BTM lookups also carry `targetPipeline` now, and
  matched docs run through target formatters (Translate `_locale`).
  `ResultSet` selects a single matching junction row (shared helper with the
  unhydrated path) instead of hydrating the whole junction list as one
  entity. Red-green proven by
  `TranslateBehaviorTestBase::testLocalePropertyIsSetInMatchingDataWhenUsingContainedMatching`.
- **Composite-key BelongsToMany** — `joinForeignKey`/`targetForeignKey` were
  typed `?string`, so a composite (array) key crashed with a `TypeError`
  while generating the reciprocal association, and composite `$lookup` joins
  had no form (Mongo has no multi-field `localField`). Both properties are
  now `string|array|null` (with a `keyFieldList()` normalizer, so a disabled
  `false` key can no longer materialize as a numeric column). Single-column
  pipelines are unchanged; composite junction sides join via `let` + `$expr`
  `$and` (same shape as `Association::attachLookupKeys()`, behavior stages
  appended after the join match), composite target sides match by per-column
  `$in` membership against the link array, and composite junction FK columns
  inherit their binding column types from the source/target schema
  (`configureJunctionSchema()`), so `date` keys convert on write and read.
  `find()` with junction conditions (`appendJunctionJoin()`) handles composite
  target keys the same way. `ResultSet` BTM hydration keys junction/target
  rows through the new `BelongsToMany::junctionKey()`/`targetKey()` (tuple
  keys for composite joins, legacy single-column shape otherwise). Test setup mirrors the cake60 DDL
  (`composite_article_pk` on `author_id, created`): `schema_mongo.php` gained
  the `composite_key_articles` entry and the test sets the composite primary
  key. Red-green proven by
  `BelongsToManyTest::testReplaceLinksComplexTypeForeignKey`.
- **Junction FK columns inherit binding column types** — `configureJunctionSchema()` hardcoded `objectid` for single-column junction FKs, so string-UUID keys (and any non-ObjectId PK) converted on write and never joined back on contain. Single FK columns now inherit the binding column type from the source/target schema (unknown schemas keep the legacy `objectid` default); composite columns already did via the composite-key work above. Red-green proven by `BelongsToManyTest::testReplaceLinkBinaryUuid` (debugging note: a stale `binData` validator left on the local test database's junction collection poisoned `describe()` and masked the fix until the collection was dropped — validators persist across runs and only `schema_mongo.php`-declared collections are rebuilt).
- **Association subquery `let` vars are collision-free positional names** —
  `Association::subPipelineParentScope()` sanitized nested paths with a regex
  (`a.b` and flat `a_b` both became `parent_a_b`, the second silently
  overwrote the first). Variables are now positional (`parent_0`,
  `parent_1`, …). Red-green proven by
  `AssociationTest::testSubPipelineParentScopeKeepsCollidingFieldsDistinct`.
- **Empty condition subqueries compile to match-nothing** —
  `Association::conditionsForDocument()` substituted a no-row subquery with
  `null`, and Mongo `{field: null}` matches documents where the field is
  missing (SQL `= NULL` matches nothing). Empty results now become
  `field: {$in: []}` (`InExpression`) or `$expr: {$eq: [1, 0]}` for
  non-field comparisons. Red-green proven by
  `LinkConstraintTest::testConditionsForDocumentEmptySubqueryMatchesNothing`.
  `LinkConstraint::countLinks()` also restores swapped association conditions
  by explicit flag instead of a `null` check.
- **`ODM\EagerLoader::loadExternal()` returns early on empty results** — a
  `contain()` on an empty parent set fell through to the foreign-key check and
  threw "Unable to load `X` association. Ensure foreign key in `Y` is
  selected" (a truthy-but-empty `ResultSet` passed the first guard; Cake
  short-circuits again after `iterator_to_array`). The second empty guard
  mirrors `cake60` `EagerLoader::loadExternal()`. Regression test
  `ContainOptionsTest::testContainOnEmptyResultReturnsEmptyWithoutError`
  (red-green proven). Found while verifying the documentation snippets
  (`retrieving-data-and-resultsets#using-finders-to-load-data#3`).
- **`Database\ResultSet` buffers single-pass cursor rows** — combining
  `first()` / `count()` / `toArray()` on one result set died with "Cannot
  rewind a generator that was already run". Rows are buffered via
  `BufferedIterator` on construction (mirrors `ODM\ResultSet`). New
  `tests/TestCase/Database/ResultSetTest.php` (red-green proven). Found while verifying
  the documentation snippets (`database-basics#interacting-with-results#1`).
- **`Database\FunctionsBuilder::extract()`/`datePart()`/`dayOfWeek()` emit
  `{date: <expression>}`** — Mongo date operators (`$year`, `$dayOfWeek`, …)
  require the `{date:}` wrapper; the builder rendered a bare operand, which
  the server rejects ("missing 'date' argument"). `IdentifierExpression`
  args render to their `$field` path. Found while verifying the documentation snippets
  (`query-builder#using-identifiers-in-expressions#1`).
- **`Database\Expression\QueryExpression::setConjunction()` keeps stored
  conditions** — switching conjunction used to orphan already-added conditions
  (compile read a missing key: "Undefined array key" warning + silently empty
  result). Conditions now move under the new conjunction. Found while verifying the
  documentation snippets (`expr([...])->setConjunction('$or')`).
- **`Database\Aggregation\Stage\Search` emits valid `$search` wire format** —
  `getExpression()` no longer wraps the Atlas operators under a bogus `search`
  key; the operator document (`text`, `compound`, …) is emitted directly with
  `index` as a sibling (correct `{ "$search": { "index": ..., "text": ... } }`).
  `SearchTest` updated to assert the correct shape (red → green).
- **Associations fully green** — HasMany/BelongsTo/HasOne/
  BelongsToMany/SelectOrderGroupClause suites:
  - `HasMany` test schemas type `_id`/FKs as `objectid` (not integer) — fixes
    sorting/unlink/saveReplace integration tests; eager loader applies
    `contain`, merges association + per-load conditions (closures preserved),
    and calls `find('all')`.
  - `BelongsTo::canBeJoined()` returns true; `foreignKey => false` loads by
    conditions alone (SelectLoader conditions-only path); auto-selected FKs are
    hidden from hydrated results via entity `_hidden` (checked as
    `EntityInterface`, cake parity).
  - `BelongsToMany::unlink()` re-fetches junction links that lack `_id` (the
    hydration drops it) before `deleteMany`.
  - The Database-layer join facade records `$lookup` aliases; `ResultSet`
    hydrates the nested join arrays into target Documents.
- **Deep `notMatching()` preserves no-match rows ** —
  `EagerLoader::setMatching()` merges options correctly (`$options + $defaults`,
  so an explicit `negateMatch` from `notMatching()` is no longer dropped); a
  matching node with matching children defers its negation (`deferNegateMatch`)
  to the deepest node, unwinding outer associations with
  `preserveNullAndEmptyArrays`. `testNotMatchingDeep` green (authors without
  articles now survive the anti-join).
- **Contain inside a `joinWith` builder raises `DatabaseException`** — `EagerLoader::applyQueryBuilder()` rejects nested `contain()` when
  the association is matched via `$lookup` (cake60 JOIN-strategy parity);
  `SelectQuery::sql()` attaches eager associations so the exception fires and
  the compiled pipeline reflects the lookup stages.
- **`joinWith` matching is filter-only ** — `ResultSet::applyMatchingData()`
  no longer exposes `_matchingData` (nor the joined property) when the matching
  config carries `fields => false` (cake parity: `innerJoinWith`/`leftJoinWith`/
  `notMatching` filter rows without leaking the joined document).
  `testInnerJoinWith`/`testInnerJoinWithNested`/`testLeftJoinWith` green.
- **SelectQuery select/selectAllExcept accept repositories ** —
  `select()`/`selectAlso()` accept a `BaseCollection`/`Association` (selects its
  schema columns, cake6 parity); `selectAllExcept()` accepts a
  `BaseCollection`/`Association` and always keeps the `_id` primary key;
  `BaseCollection::setSchema()` accepts a field array (delegates to
  `setSchemaFromArray()`). `testSelectAllExcept*`/`testSelectWithTableAndAssociationInstance`
  rewritten to the ODM projection map.
- **Count results-cache ** — `SelectQuery::count()` caches the
  result in `$resultsCount` until the query is modified (cake6
  `count()` → `performCount()` + `dirty()` reset); `APPEND`/`PREPEND`/`OVERWRITE`
  constants added. `testCountCache*`/`testCountWithRebinding` rewritten from the
  broken Mockery-partial to a real query with a `counter()` closure.
- **Query `__debugInfo` mirrors cake6 ** — Database `Query::__debugInfo()`
  returns `(help)`/`sql`/`params`/`role`/`defaultTypes`/`executed` (Mongo has no
  value binder, so `params` is empty); ODM `SelectQuery::__debugInfo()` adds
  `mapReducers` and `matching` (via `EagerLoader::getMatching()`).
  `testDebugInfo` asserts the full shape.
- **`having()` flattens nested expressions ** —
  `QueryCompiler::having()` unwraps `MongoExpressionInterface` instances nested
  inside the conditions array (`having([$exp->gte('col', 2)])`), matching cake.
- **`$group` merges select aggregates ** — `buildGroupStage()`
  folds computed `select()` fields into the `$group` accumulators (`$count` →
  `$sum: 1`, cake `COUNT(*)` parity) and a group-aware `$project` restores the
  group fields from `_id`. `testHavingOnAnAggregatedField` green.
- **Deep/nested matching pipelines ** — `matching()`/`notMatching()`
  with dot-notation paths now build correct `$lookup` chains: each nested
  matching stage prefixes its lookup `localField` with the **unwound parent
  property** (`articles._id`, `articles_tags.tag_id`), passed through the
  dispatch recursion; match conditions stay property-prefixed after `$unwind`
  (`tags._id`/`tag.name`) instead of being alias-stripped back to the root row.
  `_matchingData` is keyed by the association **alias**, not the alias path.
  A `matching()` call inside a matching query builder (e.g.
  `matching('articles.articlesTags', fn($q) => $q->matching('tags', ...))`)
  now surfaces as nested matching loadables (`_matching` config carried by
  `applyQueryBuilder`). `testMatchingDotNotation`, `testContainInAssociationMatching`,
  `testNotMatchingNested` green.
- **`negateMatch` anti-join with conditions ** —
  `notMatching()` with a builder now inverts correctly: conditions land inside
  the `$lookup` pipeline and the row survives via `$match [<property> => null]`
  (BelongsTo/HasMany/BelongsToMany), instead of `$match` on the prefixed
  conditions wiping out the non-matching rows. `testNotMatching`,
  `testNotMatchingBelongsToMany` green. `applyMatchingData` drops `_join_*` and
  skips `_matchingData` for negated matches.
- **BelongsToMany `_joinData` drops `_id` ** —
  hydrated `groupResult()` junction hydration unsets the junction `_id` before
  attaching as `_joinData`, matching cake. `testHydrateBelongsToMany` green.
- **Contain finders + association finder wiring ** —
  `HasMany::eagerLoader()` honors the containment `finder` option (custom
  finders like `published`/`slugged` apply to the target query); `SelectLoader`
  preserves non-integer row keys when injecting one-to-many results, so
  finder `indexBy` keys (slug) survive eager loading. `testContainFinderHasMany*`
  and `testCustomFinderInBelongsTo` green; `updateAll` test condition rewritten
  (`['1 = 1']` → `[]`).
- **QueryCompiler merge + contain closure queryBuilder ** —
  `where()`/`having()` merge conditions per-field instead of
  `array_merge_recursive` (which coerced `ObjectId` values to
  `['oid' => [...]]` and broke filter equality); `parse()` type documented.
  Contain queryBuilder closures now work (a closure's `where` isn't applied
  twice), so `testContainWithClosure`/`testContainClosureSignature` green and
  association `formatResults` closures still apply.
- **Aliased select fields cast + computed projection ** —
  `SelectQuery::select()` registers schema types for aliased fields
  (`select(['updated_time' => 'updated'])` → `updated_time` casts as `date`);
  `ResultSet::convertRowWith()` falls back to the query type map (and
  `bsonToArray` handles `UTCDateTime`); `QueryCompiler::compile()` switches to
  an aggregation `$project` when the projection contains computed (`$field`)
  values (find can't mix include + computed); `applySelectClause()` keeps
  computed aliases. `testSelectTypeInferSimpleAliases` green.
- **SelectQuery implements JsonSerializable ** —
  `SelectQuery` now implements `JsonSerializable` (cake60 ORM parity) and
  `jsonSerialize()` returns `all()`, so `json_encode($query)` yields the
  results instead of `{}`. `testJsonSerialize` green.
- **BelongsToMany matching `_matchingData` ** —
  `ResultSet::groupResult()` (hydrated) and `applyMatchingData()` (unhydrated)
  add `_matchingData.<JunctionAlias>` for BelongsToMany matching, selecting the
  junction row whose target FK matches the matched tag (and dropping `_id`);
  `_join_*` is removed. `testFilteringByBelongsToManyNoHydration` green.
- **BelongsToMany contain conditions ** —
  `BelongsToMany::buildPipeline()` filters the joined target array element-wise
  (`$filter` on `$$item.<field>`) for non-matching containment `conditions`
  (e.g. `Tags._id => ...`), mirroring the junction filter; hex `_id` condition
  values cast to `ObjectId`. `testBelongsToManyEagerLoadingNoHydration` both
  strategies green.
- **Matching `_matchingData` + BSON date cast ** —
  `ResultSet::groupResult()` and the new `applyMatchingData()` (unhydrated) key
  `_matchingData` by the association **alias** (`Comments`) instead of the
  property (`comments`), so matching rows nest like cake. `bsonToArray()`
  converts `UTCDateTime` → `Cake\I18n\DateTime` (no BSON objects leak into
  unhydrated output). `tests/schema_mongo.php` now declares `created`/`updated`
  as `date` for `comments`, `tags`, `categories`, `test_plugin_comments`,
  `auth_users`, `attachments` (fixtures store them as strings; `TestFixture`
  casts them to BSON dates), so matching/contain rows hydrate datetimes.
  `testFilteringByHasMany*` rewritten to hex `user_id`/`_id`.
- **SelectQuery sql/selectAlso/convertRow ** —
  `SelectQuery::sql()` fires `Collection.beforeFind` once (cake60 ORM parity);
  `selectAlso()` enables auto-fields so the remaining schema columns are
  selected; `ResultSet::convertRowWith()` stringifies untyped `ObjectId` values
  (e.g. `selectAlso(['extra' => '_id'])` returns hex). `testSelectAlso`/
  `testUpdate`/`testInsert`/`testDelete` rewritten to the ODM shapes (update/
  delete return affected counts, insert returns inserted `_id` list — no SQL
  `StatementInterface`).
- **SelectQuery applyOptions/count/setResult/hydrate ** —
  `applyOptions()` now handles `group`/`groupBy`/`having` and skips `null`
  values (cake60 parity); `clause('having')` added; `setResult()` keeps a
  pre-built `ResultSet` (no double-wrap); `hydrate()`/`enableHydration()` mark
  the query dirty so switching modes re-executes; `count()` with `group`/`having`
  clears the projection before appending `$count` (the `$project` stage would
  otherwise drop the count document). `testCount` rewritten onto `NumberTrees`
  (`depth` numeric) instead of `id >` on ObjectId; `testCountWithGroup` drops
  `sum('id')` (ObjectId sum). Tree fixtures (`NumberTreesFixture`,
  `MenuLinkTreesFixture`) now store `lft`/`rght` as ints and `schema_mongo.php`
  declares them `int`; `TranslatesFixture.foreign_key` now references hex `_id`
  (schema `objectId`).
- **Order expressions ** — added `Database\Expression\OrderByExpression`
  and `OrderClauseExpression` (Mongo `$sort`-shaped `MongoExpressionInterface`
  analogs of the cake classes); `QueryCompiler::orderBy()` unwraps them via
  `getConditions()`, `Query::orderByAsc()/orderByDesc()` accept expression
  fields. `clause('order')` returns the `$sort` map.
- **No-hydration eager loading ** — unhydrated `contain()` now nests
  associations into plain arrays: `SelectQuery::decorate()` runs
  `EagerLoader::loadExternal()` for both hydrated and unhydrated results;
  `ResultSet::convertRow()` recursively converts BSON values
  (`BSONDocument`/`BSONArray`→array, `ObjectId`→hex) so no driver objects leak
  into unhydrated output; `ResultSet::deconstructBelongsToMany()` resolves
  `_joinData` from lookup `_join_*` fields. `SelectQuery::dirty()` resets the
  cached `$results` (cake60 parity) so re-`select()`/`contain()` re-executes;
  `EagerLoader::contain()`/`clearContain()` detach previously attached
  `$lookup` stages instead of accumulating duplicate pipelines. Nested
  associations are dispatched to the select-loader (post-load injection via
  `SelectLoader::collectSourcePaths()`/`setByPath()`), BelongsToMany always
  builds its lookup pipeline, and `HasMany` containment `conditions`/`sort`/
  `fields`/`limit`/`skip` are applied inside the `$lookup.pipeline`. Field
  resolution now maps `Alias.id` → `_id` and strips the repository alias for
  pipeline `$match`/`$sort`/`$project` (`Association::resolvePipelineField`).
  Green: `ContainResultFetchingOneLevel`, `HasManyEagerLoading*`
  (NoHydration/FieldsAndOrder/Deep/FromSecondaryTable), `BelongsToManyEagerLoadingNoHydration`
  nesting; test rewrites `posts.id`→`posts._id`.
- **ODM copy-artifact rename (entity/table → document/collection)** — `tools/rename-odm-copy-artifacts.php`
  renames ODM-local variables and event payload keys that were copied verbatim
  from cake60: `$entity`→`$document`, `$table`→`$collection`, `->entity`→`->document`,
  and event payload key `'entity'`→`'document'` (`Collection.beforeSave`/
  `afterSave`/`beforeDelete`/`afterDelete`/`afterMarshal`/`beforeRules`/
  `afterRules`/`afterSaveCommit`/`afterDeleteCommit`). Applied across
  `src/ODM` and ODM tests. Deliberately untouched: `View\Form\DocumentContext`
  (`'entity'` is the FormHelper/ContextFactory contract), `src/Orm` bridge
  (real SQL ORM `Table`/`Entity`), `EntityTrait` method prefixes
  (`entityHas`/`entityGet`/…), and class/interface names (`EntityInterface`,
  `Cake\ORM\Table`). `PersistenceFailedException` property/getter renamed
  `$entity`/`getEntity()` → `$document`/`getDocument()` (no releases, no BC).
- **`BaseCollection::_processSave()`** now routes parent/child association saves
  through `AssociationCollection::saveParents()/saveChildren()` (cake60 parity)
  instead of its own loops: nested `associated` options (`'authors.supervisors'`
  dot-notation, contain-style arrays) are normalized via `normalizeKeys()` and
  propagated to the nested `save()`. `Collection.afterSave` fires once per saved
  document from `onSaveSuccess()` (was inside the old `saveChildren()`). Removed
  the now-dead `saveParents()`/`saveChildren()`/`normalizeAssociated()`/
  `isAssociated()` collection-local helpers.
- **Array-typed fields** — `Database\Query\QueryCompiler::castValue()` and
  `ODM\Query\CommonQueryTrait::convertValueToDatabase()` no longer wrap
  scalar/list values when the schema type is `array`: a field declared
  `bsonType: array` now persists `[1,2]` as `[1,2]` (was `[[1],[2]]` — each
  element re-wrapped by `ArrayType::toDatabase()`) and `where(['field' => 1])`
  compiles to `{field: 1}` instead of `{field: [1]}`. This unblocked
  BelongsToMany array-pivot `$pull`/load against schematized collections.
- **`bake mongo_enum`**: int enum cases without an explicit value now
  auto-increment (`foo,bar,bar_baz:9 -i` → `Foo=0, Bar=1, BarBaz=9`), matching
  `Bake\Utility\Model\EnumParser`.
- **`bake mongo_model` / `bake collection` / `bake mongofixture`**: field types
  are now canonicalized (`int`→`integer`, `bool`→`boolean`, `objectId`→`objectid`,
  `array`→`collection`, …) before `#[Field]` constant mapping, validation rules,
  and fixture sample values — matching `bake document` (was emitting raw `'int'`
  and skipping the `integer` rule).
- **`bake document` / `bake collection`**: `--connection` now defaults to
  `mongo` (was `default` from the bake common options), matching the ODM default
  `BaseCollection::defaultConnectionName()`.
- **`bake mongo_model`**: `getCollectionObject()` passes `collection` (was
  `table`, which `BaseCollection` ignores) so `--collection` is honored.
- **`bake mongo_migration`**: `collectionName()` inference fixed for
  `Remove*From*` names (`RemoveFieldsFromUsers` → `users`, was `s_from_users`)
  by matching the plural `Fields`/`Columns` alternation first.
- **Cache/lock engine runtime member names** — `Cache\MongoCacheEngine` and
  `Lock\MongoLockEngine` use the current engine member names (`$defaultConfig`,
  `$config`, `$eventClass`, `key()`, `init()`); no legacy `$_`-prefixed members
  remain. Suites: `MongoCacheEngineTest` + `MongoLockEngineTest` (52 tests).

### Fixed
- **`Association`**: `className` now defaults to the full alias (cake60 parity) so
  plugin-prefixed associations (`hasMany('TestPlugin.Comments')`) resolve the
  plugin collection class; `HasMany::options()` handles `sort` and `saveStrategy`.
- **`SelectQuery::count()`** honors `group`/`having`/`distinct`/in-pipeline loads  by routing through the `$count` aggregation pipeline; simple queries still use
  `countDocuments(filter)` (total, mirroring cake6 `performCount`).
- **`ResultSet::count()`** counts buffered rows (cake `BufferedIterator`
  semantics) instead of delegating to the query's total count — so
  `count($query->all())` matches the limit, while pagination totals stay on
  `SelectQuery::count()`. `testFindEmptyConditions` unskipped.
- `ResultSetFactoryTest::testQueryLoggingForSelectsWithZeroRows` aligned to
  cake6 (asserts the query ran as `find`, not the pre-fix `aggregate`).
- **Association `updateAll`/`deleteAll` route through `find()`** — conditions and finder applied;
  `AssociationProxyTest` now 10/10 (was 5/10). The `updateAllFromAssociationFinder` test was SQL-only
  (`'?'` placeholder + `'1=1'`) — rewritten to Mongo values.
- **EagerLoader matching separated from containments (cake6 structure)** —
  `setMatching()` stores matching in its own loader; `normalized()` returns only
  containments; `attachAssociations()`/`associationsMap()`/`attachableAssociations()`
  include matching; `clearContain()` keeps matching joins. Matching property
  paths are `_matchingData.<alias>` (cake6 parity). Ported
  `EagerLoaderTest` (cake60) to `tests/TestCase/ODM/EagerLoaderTest.php`;
  SQL-only cases (join/select-alias/auto-fields) marked skip.

### Added
- **Connection read/write roles** — dual-driver `Connection`
  (`getReadDriver()`/`getWriteDriver()`/`getDriver($role)`, `createDrivers()`
  split for `['read' => …, 'write' => …]`), `MongoDriver::getRole()` +
  `readPreference: secondaryPreferred` for the read role (via
  `MongoDriver::getOptions()`), query `connectionRole`
  (`getConnectionRole()`/`setConnectionRole()`/`useReadRole()`/`useWriteRole()`),
  `Connection::run()` routes by role, and `SelectLoader` inherits the parent
  query role. Tests: `ConnectionTest` role suite +
  `BelongsToManyTest`/`HasManyTest::testEagerLoaderConnectionRole` rewritten
  for Mongo. `read`/`write` sub-configs follow cake60 precedence (role options
  replace shared options on the top level).

### Added
- **`CollectionLocator` expanded to cake60 `TableLocator` parity** — `locations`
  + `addLocation()` (custom `Model/Collection` paths), `setConfig()`/`getConfig()`
  with "already constructed" guard, `setFallbackClassName()`/`allowFallbackClass()`,
  `genericInstances()`, shared `QueryFactory`, and `createInstance()` wiring
  (config merge, connection/connectionName, fallback collection-name
  derivation, `AssociationCollection`/`queryFactory` injection).
- **`MongoTestTrait::getMockForCollection()`** — Mockery partial mock of a
  collection registered in the locator (ODM analog of Cake `mockModel`).
- **`CounterCacheBehavior` ported to cake60 level** — `beforeSave` ignoreDirty
  tracking, `afterSave`/`afterDelete` recalc, `processAssociation` with
  original-value conditions, closure `($event, $entity, $collection, $isOriginal)`
  support, `updateCounterCache()` batch recalc, `getCount()` with finder +
  conditions. `updateAll`/`deleteAll` from an association now apply its
  configured conditions/finder.
- **`TimestampBehavior` returns `Cake\I18n\DateTime`** (was `UTCDateTime`) and
  `DateType`/`DateImmutableType` hydration returns `Cake\I18n\DateTime` /
  `DateTimeImmutable` (was native `DateTime`) — cake60 parity for datetime
  fields; `tests/bootstrap.php` sets `date_default_timezone_set('UTC')`.
- **`BaseCollection::getAssociation()` throws on missing** (cake60
  `InvalidArgumentException`) instead of returning null; added `findAssociation()`
  helper; `Marshaller`/`CounterCacheBehavior` use `hasAssociation()` guards.
- **`BaseCollection` reordered to mirror cake60 `Table.php`** — same method
  order (with ODM-only methods placed next to their cake analog and marked
  "ODM extension"), full docblocks adapted for Collection/Document/Mongo, and a
  class-level `@template TDocument` generic used in find/query signatures.
  `$queryFactory` property moved next to `$registryAlias`; `find()` is now a
  one-liner via `selectQuery()`.
- **`Document` id → `_id` read fallback** — `__get('id')`/`get('id')`/`has('id')`
  map to `_id` so cake-style `$doc->id` works after hydration/save; a plain
  `id` field still wins when present.
- **`LinkConstraint::countLinks()`** routes through the association `find()`
  (applies conditions/finder) for HasOne/HasMany/HasOne, and through `matching()`
  for BelongsToMany — link-count tests unskipped (25/35 in LinkConstraintTest).
- **`QueryExpression::eq()/notEq()` accept `IdentifierExpression`** (field-to-field
  `$expr`) in addition to plain field names; `not(equalFields(...))` composes
  field-to-field negation.

### Tests
- Ported `Rule\ExistsInNullableTest` + `Rule\LinkConstraintTest` (cake60) via
  `tools/port-test.php`; composite-FK (`ExistsIn` `array_combine`) and SQL-only
  subquery tests marked skip.
- **LinkConstraint dive** — `LinkConstraintTest` 21 → 26 passing: save-orphan ids now use
  the persisted document id (`get($orphan->getId())`), field-to-field conditions
  rewritten as `not(equalFields(...))`, association conditions/finder respected
  by `countLinks()`. Remaining 9 skips: composite-FK (2), subquery (2),
  link-count residual (5).
- **CounterCache dive** — `CounterCacheBehaviorTest` 15 → 18 passing: nullable
  `counter_cache_*` FK schema (`bsonType ['objectId','null']`) fixes the null-FK
  save, `testUpdate`/`testBindingKey` unskipped; 1 residual skip = subquery.
- Ported `Behavior\CounterCacheBehaviorTest` (18 pass / 1 skip) and
  `Behavior\TimestampBehaviorTest` (19/19).
- Ported `Locator` suite (46/46): `CollectionLocatorTest` (expanded),
  `LocatorAwareTraitTest`, `CollectionContainerTest`.
- `DateTypeTest` aligned to `Cake\I18n\DateTime` hydration.

## [1.0.0]

Initial release of `crustum/mongo` (`Crustum\Mongo`).

