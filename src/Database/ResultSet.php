<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use Cake\Collection\Collection;
use Cake\Collection\Iterator\BufferedIterator;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use InvalidArgumentException;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;
use Traversable;

/**
 * Generic database result set for raw MongoDB rows.
 *
 * Mongo cursors are single-pass iterators, so rows are buffered on
 * construction: `first()` / `count()` / `toArray()` can be combined on one
 * result set (mirrors `ODM\ResultSet`).
 *
 * @template TKey
 * @template TValue
 * @implements \Cake\Datasource\ResultSetInterface<TKey, TValue>
 * @extends \Cake\Collection\Collection<TKey, TValue>
 */
class ResultSet extends Collection implements ResultSetInterface
{
    /**
     * @param iterable<TKey, TValue> $items Raw cursor rows.
     */
    public function __construct(iterable $items)
    {
        parent::__construct(new BufferedIterator($items));
    }

    /**
     * Returns the total element count of a paginated `$facet` result.
     *
     * Reads the single outer document's `count` branch
     * (`count[0]['totalElements']`); an empty `count` branch means zero
     * matches and returns `0` without throwing.
     *
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public function totalElements(): int
    {
        return self::totalElementsForRows($this->toArray());
    }

    /**
     * Returns the total page count for a paginated `$facet` result.
     *
     * Divides the total element count by the page size, rounding up. Degenerate
     * inputs (a page size below `1`, an empty `count` branch, a missing
     * `totalElements` value) return `0` instead of throwing.
     *
     * @param int $perPage The page size.
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public function totalPages(int $perPage): int
    {
        return self::totalPagesForRows($this->toArray(), $perPage);
    }

    /**
     * Returns the total element count for raw paginated facet rows.
     *
     * @param array<array-key, mixed> $rows The raw result rows.
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public static function totalElementsForRows(array $rows): int
    {
        [, $count] = self::facetBranches($rows);
        if ($count === []) {
            return 0;
        }

        $total = self::normalizeRow($count[0] ?? null)['totalElements'] ?? null;
        if (!is_int($total)) {
            throw new InvalidArgumentException(
                'Application not possible, use the GetResult method.',
            );
        }

        return $total;
    }

    /**
     * Returns the total page count for raw paginated facet rows.
     *
     * @param array<array-key, mixed> $rows The raw result rows.
     * @param int $perPage The page size.
     * @return int
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    public static function totalPagesForRows(array $rows, int $perPage): int
    {
        if ($perPage < 1) {
            return 0;
        }

        [, $count] = self::facetBranches($rows);
        if ($count === []) {
            return 0;
        }

        $total = self::normalizeRow($count[0] ?? null)['totalElements'] ?? null;
        if (!is_int($total)) {
            return 0;
        }

        return (int)ceil($total / $perPage);
    }

    /**
     * Splits raw rows into the `docs` and `count` facet branches.
     *
     * @param array<array-key, mixed> $rows The raw result rows.
     * @return array{0: list<mixed>, 1: list<mixed>}
     * @throws \InvalidArgumentException When the rows are not a paginated facet shape.
     */
    private static function facetBranches(array $rows): array
    {
        $rows = array_values($rows);
        if (count($rows) !== 1) {
            throw new InvalidArgumentException(
                'Application not possible, use the GetResult method.',
            );
        }

        $outer = self::normalizeRow($rows[0]);
        if (!array_key_exists('docs', $outer) || !array_key_exists('count', $outer)) {
            throw new InvalidArgumentException(
                'Application not possible, use the GetResult method.',
            );
        }

        $docs = $outer['docs'];
        $count = $outer['count'];
        if ($docs instanceof Traversable) {
            $docs = iterator_to_array($docs);
        }

        if ($count instanceof Traversable) {
            $count = iterator_to_array($count);
        }

        if (!is_array($docs) || !is_array($count)) {
            throw new InvalidArgumentException(
                'Application not possible, use the GetResult method.',
            );
        }

        return [array_values($docs), array_values($count)];
    }

    /**
     * Normalizes a single result row to a plain array.
     *
     * @param mixed $row The row value.
     * @return array<string, mixed>
     */
    public static function normalizeRow(mixed $row): array
    {
        if (is_array($row)) {
            return $row;
        }

        if ($row instanceof EntityInterface) {
            return $row->toArray();
        }

        if ($row instanceof BSONDocument || $row instanceof BSONArray) {
            return self::normalizeRow($row->getArrayCopy());
        }

        if ($row instanceof Traversable) {
            return self::normalizeRow(iterator_to_array($row));
        }

        if (is_object($row)) {
            return (array)$row;
        }

        return [];
    }
}
