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
            if (self::normalize($desiredValidator) !== self::normalize($actualValidator)) {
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
                } elseif (!self::indexSignaturesEqual($index, $actualIndexes[$indexName])) {
                    $operations[] = [
                        'type' => 'dropIndex',
                        'collection' => $name,
                        'name' => $indexName,
                    ];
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

    /**
     * Compares two same-named indexes by their server-meaningful definition.
     *
     * Key order is significant in MongoDB and compares strictly. Only the
     * definition fields are compared; the `options` bag may carry
     * driver-side noise and is ignored.
     *
     * @param \Crustum\Mongo\Database\Schema\Index $desired Desired index
     * @param \Crustum\Mongo\Database\Schema\Index $actual Live index
     * @return bool
     */
    protected static function indexSignaturesEqual(Index $desired, Index $actual): bool
    {
        $a = $desired->toArray();
        $b = $actual->toArray();

        foreach (['key', 'type', 'unique', 'sparse', 'expireAfterSeconds', 'partialFilterExpression', 'collation'] as $field) {
            if (($a[$field] ?? null) !== ($b[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalizes a validator for comparison by sorting keys recursively.
     *
     * List order is preserved (pipelines, enums are ordered); only map keys
     * are sorted, so a reordered `$jsonSchema` no longer emits phantom
     * `setValidator` operations.
     *
     * @param mixed $value Validator value
     * @return mixed Normalized value
     */
    protected static function normalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::normalize(...), $value);
        }

        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = self::normalize($item);
        }

        return $value;
    }
}
