<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Migration;

use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Database\Schema\Index;

/**
 * Compares a desired schema (from documents or a dumped file) against the
 * live database and emits the deltas as migration operations.
 *
 * Operations are the same primitives the adapter executes, so `diff` output
 * can be baked directly into a migration.
 */
class SchemaDiff
{
    /**
     * Returns the operations needed to turn the live database into the
     * desired schema.
     *
     * The desired and actual schemas are maps of collection name to
     * `CollectionSchema` object.
     *
     * @param array<string, \Crustum\Mongo\Database\Schema\CollectionSchema> $desired The desired schema map
     * @param array<string, \Crustum\Mongo\Database\Schema\CollectionSchema> $actual The actual schema map (from introspection)
     * @return list<array{type: string, collection: string, index?: string, name?: string, key?: array<string, mixed>, options?: array<string, mixed>, validator?: array<string, mixed>|null}>
     */
    public function diff(array $desired, array $actual): array
    {
        $operations = [];

        foreach ($desired as $name => $definition) {
            if (!isset($actual[$name])) {
                $operations = [
                    ...$operations,
                    $this->createCollectionOp($name, $definition),
                    ...$this->desiredIndexOps($name, $definition),
                ];

                continue;
            }

            $actualDef = $actual[$name];

            $desiredValidator = $definition->validator()->toArray();
            $actualValidator = $actualDef->validator()->toArray();
            if ($desiredValidator !== $actualValidator) {
                $operations[] = [
                    'type' => 'setValidator',
                    'collection' => $name,
                    'validator' => $desiredValidator !== [] ? $desiredValidator : null,
                ];
            }

            $desiredIndexes = $definition->indexes();
            $actualIndexes = $actualDef->indexes();

            foreach ($desiredIndexes as $indexName => $index) {
                if (!isset($actualIndexes[$indexName])) {
                    $operations[] = $this->createIndexOp($name, $indexName, $index);
                }
            }

            foreach ($actualIndexes as $indexName => $index) {
                if (!isset($desiredIndexes[$indexName])) {
                    $operations[] = [
                        'type' => 'dropIndex',
                        'collection' => $name,
                        'name' => $indexName,
                    ];
                }
            }
        }

        foreach (array_keys($actual) as $name) {
            if (!isset($desired[$name])) {
                $operations[] = [
                    'type' => 'dropCollection',
                    'collection' => $name,
                ];
            }
        }

        return $operations;
    }

    /**
     * Builds the "create collection" operation with validator and indexes.
     *
     * @param string $name Collection name
     * @param \Crustum\Mongo\Database\Schema\CollectionSchema $definition Collection schema
     * @return array{type: string, collection: string, options: array<string, mixed>}
     */
    protected function createCollectionOp(string $name, CollectionSchema $definition): array
    {
        $validator = $definition->validator()->toArray();

        return [
            'type' => 'createCollection',
            'collection' => $name,
            'options' => $validator !== [] ? ['validator' => $validator] : [],
        ];
    }

    /**
     * Returns the createIndex operations for the indexes declared on a
     * collection definition.
     *
     * @param string $name Collection name
     * @param \Crustum\Mongo\Database\Schema\CollectionSchema $definition Collection schema
     * @return list<array{type: string, collection: string, name: string, key: array<string, mixed>, options: array<string, mixed>}>
     */
    protected function desiredIndexOps(string $name, CollectionSchema $definition): array
    {
        $ops = [];
        foreach ($definition->indexes() as $indexName => $index) {
            $ops[] = $this->createIndexOp($name, $indexName, $index);
        }

        return $ops;
    }

    /**
     * Returns a single createIndex operation.
     *
     * @param string $name Collection name
     * @param string $indexName Index name
     * @param \Crustum\Mongo\Database\Schema\Index $index Index object
     * @return array{type: string, collection: string, name: string, key: array<string, mixed>, options: array<string, mixed>}
     */
    protected function createIndexOp(string $name, string $indexName, Index $index): array
    {
        $options = $index->createIndexOptions();

        return [
            'type' => 'createIndex',
            'collection' => $name,
            'name' => $indexName,
            'key' => $index->getKey(),
            'options' => $options,
        ];
    }
}
