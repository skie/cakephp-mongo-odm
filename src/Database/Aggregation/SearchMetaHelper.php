<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

/**
 * `$searchMeta` collector helpers.
 *
 * Builds facet/count collector specs for the `SearchMeta` stage. Every helper
 * returns a plain spec array, so its output can be passed straight into the
 * raw-array entry points (`AggregationBuilder::searchMeta()`,
 * `SearchMeta::__construct()`) and merged with `combine()`.
 *
 * Shapes mirror mongodb-pipeline-builder's `SearchMetaHelper` and
 * `FacetSearch`/`CountOptions` models (`lib/models/shared/*`), read-only
 * reference.
 */
final class SearchMetaHelper
{
    /**
     * Build a `facet` collector spec.
     *
     * @param array<string, array<string, mixed>> $facets Facet definitions by name.
     * @param array<string, mixed>|null $operator Operator to facet over (e.g. `SearchSpec` output).
     * @return array<string, mixed> The `facet` collector spec.
     */
    public static function facet(array $facets, ?array $operator = null): array
    {
        $facet = [];
        if ($operator !== null) {
            $facet['operator'] = $operator;
        }

        $facet['facets'] = $facets;

        return ['facet' => $facet];
    }

    /**
     * Build a `count` collector spec.
     *
     * @param string $type Count type (`lowerBound` or `total`).
     * @param int|null $threshold Exact-count threshold for `lowerBound`.
     * @return array<string, mixed> The `count` collector spec.
     */
    public static function count(string $type = 'lowerBound', ?int $threshold = null): array
    {
        $count = ['type' => $type];
        if ($threshold !== null) {
            $count['threshold'] = $threshold;
        }

        return ['count' => $count];
    }

    /**
     * Build a string facet definition.
     *
     * @param string $path Field path indexed as `stringFacet`.
     * @param int|null $numBuckets Max facet categories to return.
     * @return array<string, mixed> The facet definition.
     */
    public static function stringFacet(string $path, ?int $numBuckets = null): array
    {
        $facet = ['type' => 'string', 'path' => $path];
        if ($numBuckets !== null) {
            $facet['numBuckets'] = $numBuckets;
        }

        return $facet;
    }

    /**
     * Build a numeric facet definition.
     *
     * @param string $path Field path indexed as `numberFacet`.
     * @param list<int|float> $boundaries Ascending bucket boundaries.
     * @param string|null $default Bucket name for out-of-range documents.
     * @return array<string, mixed> The facet definition.
     */
    public static function numberFacet(string $path, array $boundaries, ?string $default = null): array
    {
        $facet = ['type' => 'number', 'path' => $path, 'boundaries' => $boundaries];
        if ($default !== null) {
            $facet['default'] = $default;
        }

        return $facet;
    }

    /**
     * Build a date facet definition.
     *
     * @param string $path Field path indexed as `dateFacet`.
     * @param list<mixed> $boundaries Ascending date bucket boundaries.
     * @param string|null $default Bucket name for out-of-range documents.
     * @return array<string, mixed> The facet definition.
     */
    public static function dateFacet(string $path, array $boundaries, ?string $default = null): array
    {
        $facet = ['type' => 'date', 'path' => $path, 'boundaries' => $boundaries];
        if ($default !== null) {
            $facet['default'] = $default;
        }

        return $facet;
    }

    /**
     * Merge collector specs into one `$searchMeta` body.
     *
     * @param array<string, mixed> ...$collectors Collector specs (e.g. `facet()` + `count()` output).
     * @return array<string, mixed> The merged `$searchMeta` spec.
     */
    public static function combine(array ...$collectors): array
    {
        return array_merge(...$collectors);
    }
}
