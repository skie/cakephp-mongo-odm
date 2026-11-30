<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db;

use InvalidArgumentException;

/**
 * Immutable identity of a collection (name + creation options).
 *
 * Mongo replacement for the `Migrations\Db\Table\TableMetadata` value object.
 * Only the name guard and options bag are ported; SQL-only slots (partition)
 * are intentionally omitted.
 */
final class CollectionMetadata
{
    /**
     * Constructor.
     *
     * @param string $name Collection name
     * @param array<string, mixed> $options Collection creation options
     * @throws \InvalidArgumentException On empty collection name
     */
    public function __construct(
        public readonly string $name,
        public readonly array $options = [],
    ) {
        if ($name === '') {
            throw new InvalidArgumentException('Collection metadata requires a non-empty collection name.');
        }
    }
}
