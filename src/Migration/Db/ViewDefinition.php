<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db;

use InvalidArgumentException;

/**
 * Immutable definition of a read-only MongoDB view.
 *
 * Covers `db.createCollection(viewName, {viewOn, pipeline})`. The upstream
 * `materialized` flag (Postgres-only) has no Mongo analog and is omitted.
 */
final readonly class ViewDefinition
{
    /**
     * Constructor.
     *
     * @param string $viewName View name
     * @param string $viewOn Source collection name
     * @param list<array<string, mixed>> $pipeline Aggregation pipeline
     * @param array<string, mixed> $options View options (collation, …)
     */
    public function __construct(
        public string $viewName,
        public string $viewOn,
        public array $pipeline,
        public array $options = [],
    ) {
        if ($viewName === '') {
            throw new InvalidArgumentException('View definition requires a non-empty view name.');
        }

        if ($viewOn === '') {
            throw new InvalidArgumentException('View definition requires a non-empty source collection name.');
        }
    }
}
