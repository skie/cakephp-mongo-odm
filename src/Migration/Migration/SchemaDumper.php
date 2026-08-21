<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Migration;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CollectionSchema;

/**
 * Dumps live Mongo schema into typed `CollectionSchema` objects suitable
 * for `SchemaDiff` comparison and lock file serialization.
 *
 * Each value in the returned map is a `CollectionSchema` containing the
 * validator and non-primary-key indexes (the `_id` index is excluded).
 */
class SchemaDumper
{
    /**
     * The connection to introspect.
     *
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Constructor.
     *
     * @param \Crustum\Mongo\Database\Connection $connection The connection
     */
    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the dumped schema for all collections (system and journal
     * collections excluded).
     *
     * @return array<string, \Crustum\Mongo\Database\Schema\CollectionSchema>
     */
    public function dumpAll(): array
    {
        $schema = [];
        $names = $this->connection->getSchemaCollection()->listCollections();
        sort($names);

        foreach ($names as $name) {
            if (str_starts_with($name, 'system.')) {
                continue;
            }

            if (in_array($name, ['cake_migrations', '_seeds'], true)) {
                continue;
            }

            $schema[$name] = $this->dumpCollection($name);
        }

        return $schema;
    }

    /**
     * Returns the dumped schema for a single collection.
     *
     * @param string $name Collection name
     * @return \Crustum\Mongo\Database\Schema\CollectionSchema
     */
    public function dumpCollection(string $name): CollectionSchema
    {
        $described = $this->connection->getSchemaCollection()->describe($name);
        if (!$described instanceof CollectionSchema) {
            return new CollectionSchema($name);
        }

        $schema = new CollectionSchema($name);
        $schema->setValidator($described->validator());

        foreach ($described->indexes() as $indexName => $index) {
            if (array_keys($index->getKey()) === ['_id']) {
                continue;
            }

            $schema->addIndex($indexName, [
                'key' => $index->getKey(),
                'options' => $index->createIndexOptions(),
            ]);
        }

        return $schema;
    }
}
