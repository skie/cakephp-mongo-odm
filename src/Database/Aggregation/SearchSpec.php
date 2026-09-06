<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

/**
 * Atlas Search operator spec factories.
 *
 * Builds `$search` operator spec arrays (`text`, `compound`, `phrase`,
 * `range`, `wildcard`, `equals`, `in`) for the `Search` stage. Every factory
 * returns a plain spec array, so its output can be passed straight into the
 * raw-array entry points (`AggregationBuilder::search()`, `Search::__construct()`).
 *
 * Shapes mirror mongodb-pipeline-builder's `SearchOperator` models
 * (`lib/models/shared/search-operators/*`), read-only reference.
 */
class SearchSpec
{
    /**
     * Build a `text` operator spec.
     *
     * @param list<string>|string $query Full-text query term(s).
     * @param list<string>|array{wildcard: string}|string $path Indexed field path(s) to search.
     * @param array<string, mixed> $options Extra options (`fuzzy`, `score`, `synonyms`).
     * @return array<string, mixed> The `text` operator spec.
     */
    public static function text(string|array $query, string|array $path, array $options = []): array
    {
        return ['text' => ['query' => $query, 'path' => $path] + $options];
    }

    /**
     * Build a `phrase` operator spec.
     *
     * @param list<string>|string $query Ordered phrase query term(s).
     * @param list<string>|array{wildcard: string}|string $path Indexed field path to search.
     * @param array<string, mixed> $options Extra options (`slop`, `score`).
     * @return array<string, mixed> The `phrase` operator spec.
     */
    public static function phrase(string|array $query, string|array $path, array $options = []): array
    {
        return ['phrase' => ['query' => $query, 'path' => $path] + $options];
    }

    /**
     * Build a `compound` operator spec combining clause operators.
     *
     * Empty clauses are dropped from the spec. Compound-level settings such
     * as `score` or `minimumShouldMatch` merge into the `compound` body.
     *
     * @param list<array<string, mixed>> $must Clauses that must match (AND).
     * @param list<array<string, mixed>> $mustNot Clauses that must not match (AND NOT).
     * @param list<array<string, mixed>> $should Preferred clauses boosting score (OR).
     * @param list<array<string, mixed>> $filter Clauses that must match without scoring.
     * @param array<string, mixed> $options Compound-level settings (`score`, `minimumShouldMatch`).
     * @return array<string, mixed> The `compound` operator spec.
     */
    public static function compound(
        array $must = [],
        array $mustNot = [],
        array $should = [],
        array $filter = [],
        array $options = [],
    ): array {
        $compound = array_filter([
            'must' => $must,
            'mustNot' => $mustNot,
            'should' => $should,
            'filter' => $filter,
        ]);

        return ['compound' => $compound + $options];
    }

    /**
     * Build a `range` operator spec.
     *
     * @param string $path Indexed field path to search.
     * @param array<string, mixed> $bounds Range bounds (`gt`, `gte`, `lt`, `lte`).
     * @param array<string, mixed> $options Extra options (`score`).
     * @return array<string, mixed> The `range` operator spec.
     */
    public static function range(string $path, array $bounds, array $options = []): array
    {
        return ['range' => ['path' => $path] + $bounds + $options];
    }

    /**
     * Build a `wildcard` operator spec.
     *
     * @param list<string>|string $query Query with `*`/`?` wildcards.
     * @param list<string>|array{wildcard: string}|string $path Indexed field path(s) to search.
     * @param array<string, mixed> $options Extra options (`allowAnalyzedField`, `score`).
     * @return array<string, mixed> The `wildcard` operator spec.
     */
    public static function wildcard(string|array $query, string|array $path, array $options = []): array
    {
        return ['wildcard' => ['query' => $query, 'path' => $path] + $options];
    }

    /**
     * Build an `equals` operator spec for exact-value filter clauses.
     *
     * @param string $path Indexed field path to match.
     * @param mixed $value Exact value to match.
     * @return array<string, mixed> The `equals` operator spec.
     */
    public static function equals(string $path, mixed $value): array
    {
        return ['equals' => ['path' => $path, 'value' => $value]];
    }

    /**
     * Build an `in` operator spec for exact-value list filter clauses.
     *
     * Accepts any value array and normalizes it to a list.
     *
     * @param string $path Indexed field path to match.
     * @param array<array-key, mixed> $values Exact values to match.
     * @return array<string, mixed> The `in` operator spec.
     */
    public static function in(string $path, array $values): array
    {
        return ['in' => ['path' => $path, 'value' => array_values($values)]];
    }
}
