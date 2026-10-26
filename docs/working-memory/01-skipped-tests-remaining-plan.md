# 48 — Remaining skipped tests: complexity plan

**Date**: 2026-08-19  
**Source**: `crustum/aaaa` — **SKIPPED TOTAL: 20** after M6 (was 22; 7 classes)  
**History**: `47-skipped-tests-complexity-plan.md` (DONE: S, M1–M5, M7, M10, L leftJoinWith). This file is open work only.  
**Companions**: `43-skipped-tests-honest-triage.md`, `40-selectquerytest-failure-groups.md`, `42-translate-btm-matching-gap.md`, `18-orm-tests-port-plan.md`

UUID / BinaryUuid is a separate track at the end (not inside M8/M9).

**Fixable: 6** (5 in M/L/XL + 1 UUID). **Keep skipped: 8.**

---

## Recently resolved

| Batch | Tests | Fix |
|-------|-------|-----|
| **M6** | `BelongsToMany::testReplaceLinkFailingDomainRules`, `testReplaceLinkWithConditions` | Save new targets before deleting extras (standalone Mongo has no rollback). Filter junction `$lookup` **before** the target lookup so `SpecialTags.highlighted` contain/replace sees the same rows. |

---

## Complexity tiers

| Tier | Meaning | Typical effort | Files touched |
|------|---------|----------------|---------------|
| **M** | Small feature or parity gap; 2–5 related tests | 1–2 sessions | 2–4 |
| **L** | Cross-cutting (pipeline + loader + results) | 2–4 sessions | 4+ |
| **XL** | Subsystem feature; dedicated doc exists | multi-day | many |
| **N/A** | SQL physics, env constraint, or honest platform mismatch | — | — |

S and completed M batches live in **47**. Nothing in this snapshot is S.

---

## Tier M — remaining (3 tests)

### M8 — LinkConstraint parent column — 1 test — DONE (2026-10-26)

| Test | Code | Sketch |
|------|------|--------|
| `LinkConstraint::testConditionsReferencingParentColumnWithMustNotBeLinkedIsNotLinked` | F-linkrule | Enforce link-rule conditions that reference parent columns |

**Files**: `LinkConstraint.php`.

**Resolution (cake parity, no value substitution):** cake counts via
`$source->find()->matching($name)` (join context), while the port used
`$association->find()` (no parent in scope) — reverted `countLinks()` to the
cake form. Parent refs resolve in the matching pipeline two ways:
`Association::prefixMatchConditions()` no longer prefixes `$expr`/`$nor`/`$not`
operator keys — field paths inside rewrite to the pipeline document
(source alias → root bare field, target fields → property-prefixed);
lookup sub-pipelines (HasOne `$limit: 1`, composite keys) bind parent refs to
`let` variables (positional `parent_0`, `parent_1`, …) instead of leaving
them dangling. Un-skipped;
full suite green (3511 tests, only the 2 Phase-B reds below).

### M9 — matching + contain same BTM — 1 test — DONE (2026-08-19)

| Test | Code | Sketch |
|------|------|--------|
| `SelectQuery::testNotSoFarMatchingWithContainOnTheSameAssociation` | F-RF | Distinct `$lookup.as` when matching and contain share the BTM alias |

**Files**: `EagerLoader.php`, `BelongsToMany.php`, `ResultSet.php`. Same family as 47 M1 prefix aliases.

**Resolution (surgical, in-ODM — no Database-layer changes):**
Root cause: `matching('tags')` + `contain('tags')` collide on the same `$lookup.as` (`tags`).
Contain dispatches first and claims the alias, so the matching lookup is silently skipped
(conditions dropped, no `$unwind` → `_matchingData` empty).

Fix — matching gets **distinct in-pipeline aliases** when the contain has already claimed the
short alias, so both lookups coexist instead of one overwriting the other:
1. `EagerLoader::dispatch` (BTM branch) — when a matching BTM's `aliasPath` is already in
   `attachedLookupPaths`, set `lookupAlias` / `lookupJoinAlias` (`__matching_<prop>` /
   `__matching_join_<prop>`) via the new `matchingLookupAlias()` helper before building the
   pipeline.
2. `BelongsToMany::buildPipeline` — honor `$options['lookupAlias']` / `lookupJoinAlias` for the
   target `$lookup.as`, the `$unwind`, and the negate `$match` (default stays the property name).
3. `ResultSet` — new `matchingField()` / `matchingJunctionField()` helpers; `groupResult` and
   `applyMatchingData` read the matching row/junction from those aliases; the in-pipeline BTM
   contain hydrates normally (only non-BTM dual-matching contains are skipped for external).

Pipeline now: contain `_join_tags` + `tags` (all tags); matching `__matching_join_tags` +
`__matching_tags` (sub-pipeline `$match {_id: tag2}`) + `$unwind` on `__matching_tags`.
`_matchingData.tags` = tag2 and `tags` = both tags. Test un-skipped; full suite green (2859, 0
fail/err; 20 skipped / 2 incomplete).

Also cleaned up phpstan (src passes `phpstan analyse src/` with 0 errors): MongoLogger string-keyed
command docs, EmbedStrategy redundant `is_string`, EagerLoader always-true instanceof + `$parentConfig`
type, BelongsToMany string-keyed junction conditions and a docblock on the parsed match.

### M10 — repeated association aliases, lookup strategy — 1 test — DONE (2026-10-26, no src change)

| Test | Code | Sketch |
|------|------|--------|
| `SelectQuery::testRepeatedAssociationAliases#1 ('lookup')` | F-RE | Same-alias contain chain (`ArticlesTags` → `Articles` + `Tags.Articles`); nested BTM `Tags.Articles` not loaded under `lookup` (#0 `select` passes) |

**Files**: `BelongsTo.php` (lookup path), `BelongsToMany.php`, `EagerLoader.php`. See `40-selectquerytest-failure-groups.md`.

Un-skipped with zero additional changes: the lookup path went green as a side
effect of the parent-scope pipeline work (M8 commit) — full `SelectQueryTest`
is 155/155 with no skips.

### Red detectors — parent-column refs at query level (T1/T2/T5 GREEN, 2026-10-26)

Direct ODM query detectors for the generic gap (no rule layer).
Green same-collection counterparts: `testWhere*FieldToField*` in `SelectQueryTest`.

| Test | Shape | Cake expectation | Status |
|------|-------|------------------|--------|
| `SelectQuery::testMatchingEqualFieldsParentColumn` | matching + equalFields | 5 rows (Y-comments of articles 1, 2) | GREEN |
| `SelectQuery::testMatchingNotEqParentColumn` | matching + notEq(Id, Id) | 1 row (comment 4, N vs Y) | GREEN |
| `SelectQuery::testMatchingOrGroupParentColumn` | matching + or(notEq) | 1 row (comment 4) | GREEN |

T1/T2/T5 fixed by the matching pipeline parent scope (M8 resolution above).
Contain-select and bare-find with parent refs are NOT covered by tests:
cake SQL-errors there (`no such column`), so filtered-result expectations
would be supra-cake. The cake-parity fix is strict mode (fail loudly on
unbound aliases) — Phase B, with expectException tests written alongside.

---

## Tier L — remaining (4 tests)

| Test | Code | Sketch |
|------|------|--------|
| ~~`LinkConstraint::testDisabledForeignKeyAndSubQueryConditionsWithMustNotBeLinkedIsNotLinked`~~ | F32/F33 | DONE (2026-10-26) — see below |
| ~~`LinkConstraint::testDisabledForeignKeyAndSubQueryConditionsWithMustNotBeLinkedIsLinked`~~ | F32/F33 | DONE (2026-10-26) — see below |

**Resolution:** the ported tests used cake `id` PK references — rewritten per
rung 1 of `01_-test-rewriting-guide.md` (`Articles.id` → `Articles._id`,
`RecentComments.id` → `RecentComments._id`, `Comments.id` → `Comments._id`;
`article_id`/`created` untouched). The remaining gap was real: association
subqueries had no evaluation path. `Association::conditionsForDocument()`
materializes association conditions and evaluates subquery values against the
source document (parent refs bound, `ObjectId`-cast like pipeline match
values, first-row scalar extracted); `LinkConstraint::countLinks()` swaps them
in for the matching count. `Database\Query::from()` accepts the cake alias
form `['Alias' => 'collection']` (own alias stripped at compile time).
`QueryBuilder::mapExpressionPaths()`/`matchKeyScope()` moved to the Database
layer as shared static helpers.

Follow-up hardening (2026-10-26, full suite 3511 green): `let` vars are now
positional (`parent_0`, `parent_1`, …) — the regex sanitize collided nested
`a.b` with flat `a_b`; empty subqueries compile to match-nothing
(`{$in: []}` / `$expr {$eq: [1, 0]}`, never `null` which matches missing
fields); `countLinks()` restores swapped conditions by flag. Red-green
proven by `AssociationTest::testSubPipelineParentScopeKeepsCollidingFieldsDistinct`
and `LinkConstraintTest::testConditionsForDocumentEmptySubqueryMatchesNothing`.

| Test | Code | Sketch |
|------|------|--------|
| ~~`BelongsToMany::testReplaceLinksMissingKeyData`~~ | DONE (2026-10-26) | Un-skipped, green in isolation (5/5 stable ~90ms), file run, and full paratest — no hang. The "intermittent hang / duplicate-key state" claim is stale; the `_joinData`-without-PK re-fetch path (`collectJointEntities`) and save hardening from recent commits resolved it. |
| ~~`BelongsToMany::testReplaceLinksComplexTypeForeignKey`~~ | DONE (2026-10-26) | Widened `joinForeignKey`/`targetForeignKey` to `string|array|null` + `keyFieldList()`; composite junction `$lookup` via `let`+`$expr` `$and`, composite target side via per-column `$in`, junction FK columns inherit binding types (`configureJunctionSchema`); `schema_mongo` gained `composite_key_articles` (`created: date`), test sets composite PK `(author_id, created)` mirroring cake60 DDL |

The F32/F33 pair is one feature. Composite-key BTM shares SelectLoader work.

---

## Tier XL — Translate BTM / matching (5 tests)

Do not mix with M/L. Analysis: `42-translate-btm-matching-gap.md`.

| Test | Issue |
|------|--------|
| `TranslateBehaviorShadowTable::testFindWithBTMAssociations` | DONE (2026-10-26) — BTM `$lookup` applies surrogate `targetPipeline` (EagerLoader merges it; `buildPipeline` appends to target `$lookup`, mirroring `BelongsTo`) |
| `TranslateBehaviorShadowTable::testFindSingleLocaleBelongsToMany` | DONE (2026-10-26) — junction `$lookup` gets `junctionTargetPipeline()` stages; `ResultSet` hydrates reciprocal `special_tags` for explicit-`through` (plain junctions keep `_joinData` only) |
| `TranslateBehaviorShadowTable::testLocalePropertyIsSetInMatchingDataWhenUsingContainedMatching` | DONE (2026-10-26) — nested matching stays off the root pipeline when the parent loads externally; contain child no longer overwritten (`#matching` key); builder surrogates get `triggerBeforeFind`; matching BTM carries `targetPipeline` + formatters; single junction-row selection shared helper |
| ~~`testLocalePropertyIsSetInMatchingData`~~ | ✅ PASS (HasMany matching `_locale`) |
| ~~`testLocalePropertyIsSetInMatchingDataWhenUsingDeepMatching`~~ | ✅ PASS (nested `_matchingData` `_locale`) |

Needs pipeline hooks for target `beforeFind`, junction translate, and `_matchingData._locale`.

**Status (2026-10-26): 5 of 5 pass; XL tier closed.**
- `testFindWithBTMAssociations`, `testFindSingleLocaleBelongsToMany`,
  `testLocalePropertyIsSetInMatchingDataWhenUsingContainedMatching` fixed
  (see CHANGELOG). Full suite 3511 green, no skips left in this tier.
- HasMany matching `_locale` is now green — the `_locale` stamp path (ResultSet) resolves it.
- The 3 BTM cases (target translate in `buildPipeline`, `through`-junction
  translate + `special_tags` hydration, contained-matching wiring) are all
  fixed — see status above and CHANGELOG.
- **Refined finding (2026-08-19):** the "ContainedMatching FK guard" test is deeper than the
  guard — bypassing `EagerLoader`'s FK guard, `Authors->find()->first()` returns **null**: the
  nested matching+contain pipeline drops the outer `articles` `$lookup`, so the main query
  yields no Authors rows. Real fix is nested-matching pipeline wiring; the FK guard change is
  a prerequisite only. Details: `docs/reference/42-translate-btm-matching-gap.md` §8.
- Detailed findings + staged fix plan: `docs/reference/42-translate-btm-matching-gap.md` §8.

---

## Tier N/A — keep skipped (8 tests)

| Test | Reason |
|------|--------|
| `Connection::testSimpleTransactions` | Replica set / mongos |
| `Connection::testRollback` | Same |
| `Connection::testTransactionalSuccess` | Same |
| `Connection::testTransactionalWithException` | Same |
| `Connection::testDebugKitStyleWrapPreservesExistingLogger` | DebugKit not installed |
| `ResultSetFactory::testFetchMissingDefaultAlias` | SQL select-clause default alias (F19) |
| `BelongsToMany::testEagerLoadingRequiresPrimaryKey` | `dropConstraint('primary')` — no Mongo constraints (F19) |
| ~~`BaseCollection::testLoadBelongsToDoubleJoin`~~ | DONE (2026-10-26) — un-skipped, passes as-is (`innerJoinWith` has an ODM `$lookup` analog; the "no analog" claim was stale) |

---

## Recommended fix order

```
M8  LinkConstraint parent column — DONE (2026-10-26)
M9  matching + contain same BTM — DONE
M10 repeated association aliases, lookup strategy — DONE (2026-10-26, no src change)
L   LinkConstraint F32/F33 pair — DONE (2026-10-26), then BTM missing-key / composite FK
XL  Translate BTM (42) — parallel with M/L
U   BinaryUuid / UUID PK — last
```

---

## UUID / BinaryUuid — last

Do not mix with M8/M9 or L composite DateTime FKs. Fixture/schema types must match before the replace path is meaningful.

| Test | Code | Sketch |
|------|------|--------|
| ~~`BelongsToMany::testReplaceLinkBinaryUuid`~~ | DONE (2026-10-26) | Un-skipped, green. Root cause was not the fixtures: `configureJunctionSchema()` hardcoded `objectid` for single junction FK columns, so string-UUID keys broke the join. Single FK columns now inherit the binding column type (unknown schemas keep `objectid`). String fixtures + `schema_mongo` (`_id: string`) stay as-is — no binary rewrite needed. Debugging trap: a stale `binData` validator on the local test DB's junction collection poisoned `describe()`; dropping the collection fixed the environment. |

**Files**: `tests/Fixture/BinaryUuid*.php`, `tests/schema_mongo.php`, `BelongsToMany.php`.

---

## Re-dump skips

```cmd
cd crustum
co84 test:parallel -- --display-skipped 2>&1 | php tools/phpunit-group-skipped.php
```
