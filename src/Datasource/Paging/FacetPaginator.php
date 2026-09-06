<?php
declare(strict_types=1);

namespace Crustum\Mongo\Datasource\Paging;

use ArrayIterator;
use Cake\Datasource\Paging\Exception\PageOutOfBoundsException;
use Cake\Datasource\Paging\PaginatedResultSet;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Database\ResultSet;
use InvalidArgumentException;
use Traversable;

/**
 * Paginates select queries through a single `$facet` aggregation.
 *
 * Unlike `MongoPaginator` (the `NumericPaginator` flow: one query for the
 * page plus a second query for the count), this paginator executes exactly
 * one aggregation — the `docs` and `count` branches travel together — and
 * wraps the outcome in the cake `PaginatedResultSet` shape, so view helpers
 * consuming `PaginatedInterface` keep working.
 */
class FacetPaginator
{
    /**
     * @param int $defaultPerPage The page size used when none is given.
     * @param int $maxLimit The maximum page size; larger values are clamped.
     */
    public function __construct(
        private int $defaultPerPage = 20,
        private int $maxLimit = 100,
    ) {
        if ($this->defaultPerPage < 1) {
            throw new InvalidArgumentException('Default page size must be at least 1.');
        }

        if ($this->maxLimit < 1) {
            throw new InvalidArgumentException('Maximum limit must be at least 1.');
        }
    }

    /**
     * Paginates the query with one aggregation execution.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $query The query to paginate.
     * @param int $page The page number, starting at 1.
     * @param int|null $perPage The page size, defaulting to the configured default.
     * @return \Cake\Datasource\Paging\PaginatedResultSet<int, array<string, mixed>> The page documents with cake paging params.
     * @throws \InvalidArgumentException When the page number is below 1.
     * @throws \Cake\Datasource\Paging\Exception\PageOutOfBoundsException When the requested page exceeds the total pages.
     */
    public function paginate(SelectQuery $query, int $page = 1, ?int $perPage = null): PaginatedResultSet
    {
        if ($page < 1) {
            throw new InvalidArgumentException(sprintf('The page %d does not exist.', $page));
        }

        $resolvedPerPage = $perPage ?? $this->defaultPerPage;
        if ($resolvedPerPage > $this->maxLimit) {
            $resolvedPerPage = $this->maxLimit;
        }

        $paginated = clone $query;
        $paginated->paginate($resolvedPerPage, $page);

        $rows = array_values($paginated->all()->toArray());

        $totalElements = ResultSet::totalElementsForRows($rows);
        $totalPages = ResultSet::totalPagesForRows($rows, $resolvedPerPage);
        $currentPage = $totalElements === 0 ? 1 : $page;
        $docs = $totalElements === 0 ? [] : $this->pageDocs($rows);

        $params = $this->pagingParams($docs, $totalElements, $totalPages, $currentPage, $resolvedPerPage, $page);

        if ($totalElements > 0 && $page > $totalPages) {
            throw new PageOutOfBoundsException([
                'requestedPage' => $page,
                'pagingParams' => $params,
            ]);
        }

        return new PaginatedResultSet(new ArrayIterator($docs), $params);
    }

    /**
     * Builds the cake paging params for the paginated result.
     *
     * @param list<array<string, mixed>> $docs The current page documents.
     * @param int $totalElements The total matching element count.
     * @param int $totalPages The total page count.
     * @param int $currentPage The effective current page number.
     * @param int $perPage The page size.
     * @param int $requestedPage The requested page number.
     * @return array<string, mixed>
     */
    protected function pagingParams(
        array $docs,
        int $totalElements,
        int $totalPages,
        int $currentPage,
        int $perPage,
        int $requestedPage,
    ): array {
        $count = count($docs);
        $start = $count > 0 ? ($currentPage - 1) * $perPage + 1 : 0;

        return [
            'count' => $count,
            'totalCount' => $totalElements,
            'perPage' => $perPage,
            'pageCount' => $totalPages,
            'currentPage' => $currentPage,
            'requestedPage' => $requestedPage,
            'start' => $start,
            'end' => $count > 0 ? $start + $count - 1 : 0,
            'hasPrevPage' => $currentPage > 1,
            'hasNextPage' => $currentPage < $totalPages,
        ];
    }

    /**
     * Extracts the normalized current page documents from facet rows.
     *
     * @param array<array-key, mixed> $rows The raw `$facet` result rows.
     * @return list<array<string, mixed>>
     */
    protected function pageDocs(array $rows): array
    {
        $outer = ResultSet::normalizeRow($rows[0] ?? []);
        $docs = $outer['docs'] ?? [];
        if ($docs instanceof Traversable) {
            $docs = iterator_to_array($docs);
        }

        if (!is_array($docs)) {
            return [];
        }

        return array_values(array_map(
            ResultSet::normalizeRow(...),
            $docs,
        ));
    }
}
