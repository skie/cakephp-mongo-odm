<?php
declare(strict_types=1);

/**
 * Namespaced predicate functions for MongoDB filter conditions.
 *
 * Deferred-predicate spelling for `where()` conditions:
 * `['field' => greaterThan(1)]` resolves to the BSON fragment when the
 * condition array is compiled. Mirrors the upstream function surface
 * one-to-one; resolution is BSON-native (see {@see Predicate}).
 *
 * SQL `LIKE` patterns (`%`, `_`) are converted to MongoDB regex on
 * resolve; subquery membership is the caller's job — pass value
 * lists (loaders resolve the membership, see the query docs).
 *
 * @ported-from \Cake\Database\Expression\functions.php
 */

namespace Crustum\Mongo\Database\Expression;

use Crustum\Mongo\Database\Enum\PredicateOperation;

/**
 * Creates an equality predicate, using IS NULL when the value is null.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function equals(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::EQUALS, [$value], $type);
}

/**
 * Creates an inequality predicate, using IS NOT NULL when the value is null.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notEquals(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_EQUALS, [$value], $type);
}

/**
 * Creates a predicate for a field greater than the supplied value.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function greaterThan(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::GREATER_THAN, [$value], $type);
}

/**
 * Creates a predicate for a field greater than or equal to the supplied value.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function greaterThanOrEquals(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::GREATER_THAN_OR_EQUALS, [$value], $type);
}

/**
 * Creates a predicate for a field less than the supplied value.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function lessThan(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::LESS_THAN, [$value], $type);
}

/**
 * Creates a predicate for a field less than or equal to the supplied value.
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function lessThanOrEquals(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::LESS_THAN_OR_EQUALS, [$value], $type);
}

/**
 * Creates a predicate for a field matching the supplied SQL pattern.
 *
 * `%` and `_` follow SQL `LIKE` semantics; the pattern converts to
 * MongoDB regex on resolve.
 *
 * @param mixed $value The SQL pattern value.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function like(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::LIKE, [$value], $type);
}

/**
 * Creates a predicate for a field not matching the supplied SQL pattern.
 *
 * `%` and `_` follow SQL `LIKE` semantics; the pattern converts to
 * MongoDB regex on resolve.
 *
 * @param mixed $value The SQL pattern value.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notLike(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_LIKE, [$value], $type);
}

/**
 * Creates a predicate for a field matching the supplied raw regex.
 *
 * The pattern is used verbatim as `$regex` (no `%` / `_` translation).
 *
 * @param mixed $value The raw regex pattern.
 * @param string $options Regex options (for example `i`).
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function regex(mixed $value, string $options = '', ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::REGEX, [$value, $options], $type);
}

/**
 * Creates a predicate for a field not matching the supplied raw regex.
 *
 * The pattern is used verbatim as `$regex` (no `%` / `_` translation).
 *
 * @param mixed $value The raw regex pattern.
 * @param string $options Regex options (for example `i`).
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notRegex(mixed $value, string $options = '', ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_REGEX, [$value, $options], $type);
}

/**
 * Creates a predicate for a field distinct from the supplied value.
 *
 * Null-safe inequality (`$ne` semantics, documented).
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function isDistinctFrom(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::IS_DISTINCT_FROM, [$value], $type);
}

/**
 * Creates a predicate for a field not distinct from the supplied value.
 *
 * Null-safe equality (bare equality, documented).
 *
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function isNotDistinctFrom(mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::IS_NOT_DISTINCT_FROM, [$value], $type);
}

/**
 * Creates an in predicate using the value list semantics.
 *
 * Pass a value list; resolve sub-finds to lists before use —
 * expressions are rejected with a clear error instead of
 * silently degrading.
 *
 * @param mixed $values The membership values.
 * @param string|null $type The element binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function in(mixed $values, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::IN, [$values], $type);
}

/**
 * Creates a notIn predicate using the value list semantics.
 *
 * Pass a value list; resolve sub-finds to lists before use —
 * expressions are rejected with a clear error instead of
 * silently degrading.
 *
 * @param mixed $values The membership values.
 * @param string|null $type The element binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notIn(mixed $values, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_IN, [$values], $type);
}

/**
 * Creates an inOrNull predicate using the value list semantics.
 *
 * Pass a value list; resolve sub-finds to lists before use —
 * expressions are rejected with a clear error instead of
 * silently degrading.
 *
 * @param mixed $values The membership values.
 * @param string|null $type The element binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function inOrNull(mixed $values, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::IN_OR_NULL, [$values], $type);
}

/**
 * Creates a notInOrNull predicate using the value list semantics.
 *
 * Pass a value list; resolve sub-finds to lists before use —
 * expressions are rejected with a clear error instead of
 * silently degrading.
 *
 * @param mixed $values The membership values.
 * @param string|null $type The element binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notInOrNull(mixed $values, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_IN_OR_NULL, [$values], $type);
}

/**
 * Creates a between predicate with independently bound range endpoints.
 *
 * @param mixed $from The beginning of the range.
 * @param mixed $to The end of the range.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function between(mixed $from, mixed $to, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::BETWEEN, [$from, $to], $type);
}

/**
 * Creates a notBetween predicate with independently bound range endpoints.
 *
 * @param mixed $from The beginning of the range.
 * @param mixed $to The end of the range.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function notBetween(mixed $from, mixed $to, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::NOT_BETWEEN, [$from, $to], $type);
}

/**
 * Creates an isNull predicate without binding a value.
 *
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function isNull(): Predicate
{
    return new Predicate(PredicateOperation::IS_NULL);
}

/**
 * Creates an isNotNull predicate without binding a value.
 *
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function isNotNull(): Predicate
{
    return new Predicate(PredicateOperation::IS_NOT_NULL);
}

/**
 * Creates a comparison using a trusted BSON operator and a bound value.
 *
 * The operator is query structure and must never be taken from untrusted
 * input. Prefer a dedicated predicate function when one exists.
 *
 * @param string $operator The trusted BSON operator (for example `$gt`).
 * @param mixed $value The value or expression to compare.
 * @param string|null $type The binding type, overriding the surrounding field type.
 * @return \Crustum\Mongo\Database\Expression\Predicate
 */
function comparison(string $operator, mixed $value, ?string $type = null): Predicate
{
    return new Predicate(PredicateOperation::COMPARISON, [$operator, $value], $type);
}

/**
 * Marks a reference to the outer query row inside a subquery filter.
 *
 * The marker is only valid inside a `whereExists()` / `whereNotExists()` /
 * `whereInQuery()` / `whereNotInQuery()` subquery, where it compiles to a
 * `$lookup` `let` variable (`$$name`). The correlation is always explicit:
 * the marker is the outer side, the condition key (or the plain side of
 * `equalFields()`) is the inner side.
 *
 * @param string $path Bare outer field path (for example `_id`).
 * @return \Crustum\Mongo\Database\Expression\OuterRef
 */
function outerRef(string $path): OuterRef
{
    return new OuterRef($path);
}
