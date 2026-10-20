<?php
declare(strict_types=1);

namespace Crustum\Mongo\Explorator;

use Cake\Collection\CollectionInterface;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\ResultSetInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\ResultSet;
use Cake\ORM\Table;
use Closure;
use Crustum\Explorator\Builder;
use Crustum\Explorator\Engine\Engine;
use Crustum\Explorator\Exception\ExploratorException;
use Crustum\Explorator\Support\RemoveableExploratorCollection;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\SearchMetaHelper;
use Crustum\Mongo\Database\Aggregation\SearchSpec;
use Crustum\Mongo\Database\Connection;
use DateTimeInterface;
use InvalidArgumentException;
use LogicException;
use MongoDB\BSON\Serializable as BsonSerializable;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection as MongoCollection;
use MongoDB\Database as MongoDatabase;
use Override;
use Traversable;

/**
 * Atlas Search Explorator engine.
 *
 * MongoDB Atlas Search backend for Explorator (`crustum/explorator`), ported
 * from `mongodb/laravel-mongodb` `ScoutEngine` to the Explorator `Engine`
 * contract. A "search index" is a MongoDB collection carrying an Atlas Search
 * index (default name `explorator`); indexed documents live in a **separate**
 * collection from the model collection.
 *
 * Explorator-idiomatic engine (Explorator itself links to the ORM — its
 * `Builder` carries a Cake table): index names, keys and hydration come from
 * the standard Explorator hooks (`searchableAs` / `indexableAs` /
 * `getExploratorKeyName` / `getExploratorModelsByIds`), resolved by
 * duck-typing. Mongo access goes only through
 * `Crustum\Mongo\Database\Connection` (Database layer). The search pipeline
 * is built fully with the Database aggregation layer (`AggregationBuilder`
 * + `SearchSpec` + `SearchMetaHelper`); only execution (`aggregate`) and
 * the write/index-management calls (`bulkWrite`, `deleteMany`,
 * `createSearchIndex`, …) go to the driver collection directly, as the
 * Database layer exposes no bulk or search-index DDL API. No ODM linkage
 * (`BaseCollection` / `Document` / `CollectionLocator`) in this phase —
 * that is a follow-up phase (see the `ModelInterface` pitch, plan `41-b`).
 *
 * Wiring (host application, Explorator itself is dev-only here):
 *
 * ```php
 * $manager->extend('atlas', fn() => new AtlasSearchEngine(
 *     $mongoConnection,
 *     (bool)Configure::read('Explorator.soft_delete', false),
 *     (array)Configure::read('Explorator.atlas.index_definitions', []),
 *     (string)Configure::read('Explorator.atlas.index_name', 'explorator'),
 * ));
 * ```
 *
 * Atlas-only: local `mongod` has no `$search` stage. Tests needing a server
 * must skip without Atlas Search. Total counts are `lowerBound` estimates.
 *
 * @ported-from \MongoDB\Laravel\Scout\ScoutEngine
 */
class AtlasSearchEngine extends Engine
{
    use LocatorAwareTrait;

    /**
     * Atlas Search index management operations are asynchronous.
     */
    private const int WAIT_TIMEOUT_SEC = 300;

    /**
     * Default search index definition (dynamic mappings).
     *
     * @var array<string, mixed>
     */
    private const array DEFAULT_DEFINITION = [
        'mappings' => ['dynamic' => true],
    ];

    /**
     * @param \Crustum\Mongo\Database\Connection $connection Mongo connection owning the index database
     * @param bool $softDelete Whether `__soft_deleted` metadata is pushed on update
     * @param array<string, array<string, mixed>> $indexDefinitions Per-collection search index definitions
     * @param string $indexName Atlas Search index name
     */
    public function __construct(
        protected Connection $connection,
        protected bool $softDelete = false,
        protected array $indexDefinitions = [],
        protected string $indexName = 'explorator',
    ) {
    }

    /**
     * Returns the underlying Mongo connection.
     *
     * @return \Crustum\Mongo\Database\Connection
     */
    public function getConnection(): Connection
    {
        return $this->connection;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function update(iterable $entities): void
    {
        $list = collection($entities)->toList();
        if ($list === []) {
            return;
        }

        /** @var \Cake\Datasource\EntityInterface $first */
        $first = $list[0];
        $collection = $this->indexableCollection($first);

        if ($this->softDelete && $this->usesSoftDelete($first)) {
            foreach ($list as $entity) {
                if (method_exists($entity, 'pushSoftDeleteMetadata')) {
                    $entity->pushSoftDeleteMetadata();
                }
            }
        }

        $bulk = [];
        foreach ($list as $entity) {
            $searchableData = method_exists($entity, 'toSearchableArray')
                ? $entity->toSearchableArray()
                : $entity->toArray();
            $searchableData = self::serialize($searchableData);

            if ($searchableData === []) {
                $bulk[] = [
                    'deleteOne' => [
                        ['_id' => $this->exploratorKey($entity)],
                    ],
                ];

                continue;
            }

            unset($searchableData['_id']);

            $metadata = method_exists($entity, 'exploratorMetadata') ? $entity->exploratorMetadata() : [];
            $searchableData = array_replace($searchableData, $metadata);

            if (isset($searchableData['__soft_deleted'])) {
                $searchableData['__soft_deleted'] = (bool)$searchableData['__soft_deleted'];
            }

            $bulk[] = [
                'updateOne' => [
                    ['_id' => $this->exploratorKey($entity)],
                    ['$set' => $searchableData],
                    ['upsert' => true],
                ],
            ];
        }

        $collection->bulkWrite($bulk);
    }

    /**
     * Remove the given entities from the index.
     *
     * Explorator core passes either entities or a
     * `RemoveableExploratorCollection` queue payload (rows shaped
     * `array{source: string, id: mixed}`).
     *
     * @param \Crustum\Explorator\Support\RemoveableExploratorCollection|iterable<\Cake\Datasource\EntityInterface> $entities Entities to remove
     */
    #[Override]
    public function delete(iterable $entities): void
    {
        if ($entities instanceof RemoveableExploratorCollection) {
            $rows = $entities->toList();
            if ($rows === []) {
                return;
            }

            $table = $this->getTableLocator()->get((string)$rows[0]['source']);
            $this->selectCollection($this->indexableName($table), $table)->deleteMany([
                '_id' => ['$in' => $entities->exploratorKeys()],
            ]);

            return;
        }

        $list = collection($entities)->toList();
        if ($list === []) {
            return;
        }

        /** @var \Cake\Datasource\EntityInterface $first */
        $first = $list[0];
        $ids = [];
        foreach ($list as $entity) {
            $ids[] = $this->exploratorKey($entity);
        }

        $this->indexableCollection($first)->deleteMany(['_id' => ['$in' => $ids]]);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function search(Builder $builder): mixed
    {
        return $this->performSearch($builder);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function paginate(Builder $builder, int $perPage, int $page): mixed
    {
        $builder = clone $builder;
        $builder->take($perPage);

        return $this->performSearch($builder, $perPage * (max(1, $page) - 1));
    }

    /**
     * Perform the given search on the engine.
     *
     * @param \Crustum\Explorator\Builder $builder Search builder
     * @param int|null $offset Result offset
     * @return array{results: list<array<string, mixed>>, total: int}
     */
    protected function performSearch(Builder $builder, ?int $offset = null): array
    {
        $columns = array_column($builder->orders, 'column');
        if (in_array('_score', $columns, true) && in_array('score', $columns, true)) {
            throw new InvalidArgumentException(
                "Cannot sort by a field named 'score' together with Atlas Search's '_score' relevance sort.",
            );
        }

        foreach ($builder->orders as $order) {
            if ($order['column'] === '_score' && $order['direction'] === 'asc') {
                throw new InvalidArgumentException(
                    "Cannot sort by '_score' in ascending order; Atlas Search relevance score always sorts descending.",
                );
            }
        }

        $collection = $this->selectCollection(
            $builder->index ?? $this->indexName($builder->table),
            $builder->table,
        );

        if ($builder->callback instanceof Closure) {
            $result = ($builder->callback)($collection, $builder->query, $offset);
            $docs = $result instanceof Traversable ? iterator_to_array($result) : (array)$result;
            if (array_key_exists('results', $docs) && is_array($docs['results'])) {
                $results = [];
                foreach ($docs['results'] as $doc) {
                    $results[] = (array)$doc;
                }

                return ['results' => $results, 'total' => (int)($docs['total'] ?? 0)];
            }

            return ['results' => array_values($docs), 'total' => count($docs)];
        }

        $query = $builder->query ?? '';
        $should = [];
        if ($query !== '') {
            $should = [
                SearchSpec::text($query, ['wildcard' => '*'], [
                    'fuzzy' => ['maxEdits' => 2],
                    'score' => ['boost' => ['value' => 5]],
                ]),
                SearchSpec::wildcard($query . '*', ['wildcard' => '*'], [
                    'allowAnalyzedField' => true,
                ]),
            ];
        }

        $filter = [];
        foreach ($builder->wheres as $where) {
            $field = $where['field'];
            $value = $where['value'];
            if ($field === '__soft_deleted') {
                $value = (bool)$value;
            }

            $filter[] = SearchSpec::equals($field, $value);
        }

        foreach ($builder->whereIns as $field => $values) {
            $filter[] = SearchSpec::in($field, $values);
        }

        $mustNot = [];
        foreach ($builder->whereNotIns as $field => $values) {
            $mustNot[] = SearchSpec::in($field, $values);
        }

        $compound = SearchSpec::compound(
            mustNot: $mustNot,
            should: $should,
            filter: $filter,
            options: $should === [] ? [] : ['minimumShouldMatch' => 1],
        );

        $sort = [];
        foreach ($builder->orders as $order) {
            if ($order['column'] === '_score') {
                $sort['score'] = ['$meta' => 'searchScore'];
            } else {
                $sort[$order['column']] = $order['direction'] === 'asc' ? 1 : -1;
            }
        }

        $aggregation = new AggregationBuilder();
        $search = $aggregation->search($compound)
            ->index($this->indexName)
            ->option('count', SearchMetaHelper::count('lowerBound')['count']);
        if ($sort !== []) {
            $search->option('sort', $sort);
        }

        $aggregation->addFields()->field('__count', '$$SEARCH_META.count.lowerBound');

        if ($offset) {
            $aggregation->skip($offset);
        }

        if ($builder->limit !== null) {
            $aggregation->limit($builder->limit);
        }

        $rows = $this->runAggregate($collection, $aggregation->getPipeline());
        $docs = array_map(
            static fn(mixed $doc): array => (array)$doc,
            $rows,
        );

        return ['results' => $docs, 'total' => $this->countFromDocs($docs)];
    }

    /**
     * Pluck hit `_id` values.
     *
     * @param mixed $results Raw results
     * @return \Cake\Collection\CollectionInterface<array-key, mixed>
     */
    #[Override]
    public function mapIds(mixed $results): CollectionInterface
    {
        return collection($this->resultDocs($results))->extract('_id');
    }

    /**
     * Pluck hit values for a named primary key.
     *
     * @param mixed $results Raw results
     * @param string $key Key name
     * @return \Cake\Collection\CollectionInterface<array-key, mixed>
     */
    #[Override]
    public function mapIdsFrom(mixed $results, string $key): CollectionInterface
    {
        return collection($this->resultDocs($results))->extract($key);
    }

    /**
     * Hydrate hit entities in search order.
     *
     * @param \Crustum\Explorator\Builder $builder Search builder
     * @param mixed $results Raw results
     * @return \Cake\Datasource\ResultSetInterface<int, \Cake\Datasource\EntityInterface>
     */
    #[Override]
    public function map(Builder $builder, mixed $results): ResultSetInterface
    {
        $docs = $this->resultDocs($results);
        if ($docs === []) {
            return new ResultSet([]);
        }

        $objectIds = array_map(
            static fn(array $doc): mixed => $doc['_id'] ?? null,
            $docs,
        );
        $objectIds = array_values(array_filter($objectIds, static fn(mixed $id): bool => $id !== null));
        if ($objectIds === []) {
            return new ResultSet([]);
        }

        $objectIdPositions = [];
        foreach ($objectIds as $position => $id) {
            $objectIdPositions[$this->positionKey($id)] = $position;
        }

        $keyName = method_exists($builder->table, 'getExploratorKeyName')
            ? $builder->table->getExploratorKeyName()
            : 'id';

        if (method_exists($builder->table, 'getExploratorModelsByIds')) {
            $models = $builder->table->getExploratorModelsByIds($builder, $objectIds)
                ->filter(fn(EntityInterface $entity): bool => array_key_exists(
                    $this->positionKey($this->entityKey($entity, $keyName)),
                    $objectIdPositions,
                ))
                ->map(function (EntityInterface $entity) use ($docs, $objectIdPositions, $keyName): EntityInterface {
                    $result = $docs[$objectIdPositions[$this->positionKey($this->entityKey($entity, $keyName))]] ?? [];

                    foreach ($result as $metaKey => $value) {
                        if (
                            str_starts_with((string)$metaKey, '_')
                            && (string)$metaKey !== '_id'
                            && method_exists($entity, 'withExploratorMetadata')
                        ) {
                            $entity->withExploratorMetadata((string)$metaKey, $value);
                        }
                    }

                    return $entity;
                })
                ->sortBy(fn(EntityInterface $entity): int => $objectIdPositions[$this->positionKey($this->entityKey($entity, $keyName))], SORT_ASC)
                ->toList();

            return new ResultSet($models);
        }

        return new ResultSet($builder->table->find()->whereInList($keyName, $objectIds)->all()->toList());
    }

    /**
     * Lazily hydrate hit entities in search order.
     *
     * @param \Crustum\Explorator\Builder $builder Search builder
     * @param mixed $results Raw results
     * @return \Cake\Collection\CollectionInterface<int, \Cake\Datasource\EntityInterface>
     */
    #[Override]
    public function lazyMap(Builder $builder, mixed $results): CollectionInterface
    {
        return collection($this->map($builder, $results)->toList());
    }

    /**
     * Get the total count from a raw result returned by the engine.
     *
     * This is an estimate when the count exceeds the lower bound window.
     *
     * @param mixed $results Raw results
     * @return int
     */
    #[Override]
    public function getTotalCount(mixed $results): int
    {
        if (is_array($results) && array_key_exists('total', $results)) {
            return (int)$results['total'];
        }

        return $this->countFromDocs($this->resultDocs($results));
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function flush(mixed $table): void
    {
        $this->selectCollection($this->indexableName($table), $table)->deleteMany([]);
    }

    /**
     * Create the Atlas Search index for a collection.
     *
     * Accepted options: `wait` (bool, default follows
     * `Explorator.wait_for_tasks`), `definition` (overrides the configured
     * per-collection definition).
     *
     * @param string $name Collection name
     * @param array<string, mixed> $options Index options
     * @return mixed
     */
    #[Override]
    public function createIndex(string $name, array $options = []): mixed
    {
        $definition = $options['definition'] ?? $this->indexDefinitions[$name] ?? self::DEFAULT_DEFINITION;
        if (!is_array($definition) || !isset($definition['mappings'])) {
            throw new InvalidArgumentException(sprintf(
                'Invalid search index definition for collection "%s", the "mappings" key is required.',
                $name,
            ));
        }

        $database = $this->connection->getDatabase();
        if (!$this->collectionExists($database, $name)) {
            $database->createCollection($name);
        }

        $collection = $database->selectCollection($name);
        $result = $collection->createSearchIndex($definition, ['name' => $this->indexName]);

        if ($options['wait'] ?? $this->shouldWaitForTasks()) {
            $this->wait(function () use ($collection): bool {
                foreach ($this->listSearchIndexes($collection) as $index) {
                    $status = is_array($index) ? ($index['status'] ?? null) : ($index->status ?? null);
                    if ($status === 'READY') {
                        return true;
                    }
                }

                return false;
            });
        }

        return $result;
    }

    /**
     * Delete a "search index", i.e. drop the index MongoDB collection.
     *
     * The driver reports nothing on success, so there is no result to pass
     * through (unlike Laravel, whose driver returns the drop result).
     *
     * @param string $name Collection name
     */
    #[Override]
    public function deleteIndex(string $name): mixed
    {
        $this->connection->getDatabase()->dropCollection($name);

        return null;
    }

    /**
     * Serialize a searchable payload for BSON storage.
     *
     * @param mixed $value Value
     * @return mixed
     */
    public static function serialize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return new UTCDateTime($value);
        }

        if ($value instanceof BsonSerializable || !is_iterable($value)) {
            return $value;
        }

        if ($value instanceof Traversable) {
            $value = iterator_to_array($value);
        }

        return array_map(self::serialize(...), $value);
    }

    /**
     * Index collection name used when searching.
     *
     * @param mixed $table Table hook carrier
     * @return string
     */
    protected function indexName(mixed $table): string
    {
        if (is_object($table) && method_exists($table, 'searchableAs')) {
            return (string)$table->searchableAs();
        }

        if (is_object($table) && method_exists($table, 'getTable')) {
            return (string)$table->getTable();
        }

        return 'default';
    }

    /**
     * Index collection name used when writing documents.
     *
     * @param mixed $table Table hook carrier
     * @return string
     */
    protected function indexableName(mixed $table): string
    {
        if (is_object($table) && method_exists($table, 'indexableAs')) {
            return (string)$table->indexableAs();
        }

        return $this->indexName($table);
    }

    /**
     * Source table for the given entity, when registered in the locator.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return mixed
     */
    protected function tableFor(EntityInterface $entity): mixed
    {
        $source = $entity->getSource();
        if ($source === '' || !$this->getTableLocator()->exists($source)) {
            return null;
        }

        return $this->getTableLocator()->get($source);
    }

    /**
     * Index collection name for the given entity's source table.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return string
     */
    protected function indexFor(EntityInterface $entity): string
    {
        $table = $this->tableFor($entity);
        if ($table === null) {
            return 'default';
        }

        return $this->indexableName($table);
    }

    /**
     * Whether the entity's table uses the SoftDelete behavior.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return bool
     */
    protected function usesSoftDelete(EntityInterface $entity): bool
    {
        $table = $this->tableFor($entity);
        if (!$table instanceof Table) {
            return false;
        }

        return $table->hasBehavior('SoftDelete');
    }

    /**
     * Resolve the index Mongo collection for the given entity.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return \MongoDB\Collection
     */
    protected function indexableCollection(EntityInterface $entity): MongoCollection
    {
        $table = $this->tableFor($entity);

        return $this->selectCollection(
            $table !== null ? $this->indexableName($table) : 'default',
            $table,
        );
    }

    /**
     * Select an index Mongo collection by name, guarding against indexing
     * into the model's own collection.
     *
     * @param string $name Collection name
     * @param mixed $table Table hook carrier, when known
     * @return \MongoDB\Collection
     */
    protected function selectCollection(string $name, mixed $table = null): MongoCollection
    {
        if ($table !== null && is_object($table) && method_exists($table, 'getTable')) {
            $own = (string)$table->getTable();
            if ($own !== '' && $own === $name) {
                throw new LogicException(sprintf(
                    'The Atlas Search collection "%s" must use a different collection from the model collection. ' .
                    'Configure a distinct indexable collection name.',
                    $name,
                ));
            }
        }

        return $this->connection->getDatabase()->selectCollection($name);
    }

    /**
     * Explorator key value used as the `_id` filter.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return mixed
     */
    protected function exploratorKey(EntityInterface $entity): mixed
    {
        if (method_exists($entity, 'getExploratorKey')) {
            return $entity->getExploratorKey();
        }

        $keyName = method_exists($entity, 'getExploratorKeyName') ? $entity->getExploratorKeyName() : 'id';

        return $entity->get($keyName);
    }

    /**
     * Entity key value for order restoration.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @param string $keyName Key name
     * @return mixed
     */
    protected function entityKey(EntityInterface $entity, string $keyName): mixed
    {
        if (method_exists($entity, 'getExploratorKey')) {
            return $entity->getExploratorKey();
        }

        return $entity->get($keyName);
    }

    /**
     * Normalize an id for position lookups (ObjectId-safe).
     *
     * @param mixed $id Id
     * @return string|int
     */
    protected function positionKey(mixed $id): string|int
    {
        if (is_int($id) || is_string($id)) {
            return $id;
        }

        return (string)$id;
    }

    /**
     * Positions keyed by normalized id.
     *
     * @param list<mixed> $ids Ids
     * @return array<string|int, int>
     */
    protected function positionsFrom(array $ids): array
    {
        $positions = [];
        foreach ($ids as $position => $id) {
            $positions[$this->positionKey($id)] = $position;
        }

        return $positions;
    }

    /**
     * Normalize raw results to a document list.
     *
     * @param mixed $results Raw results
     * @return list<array<string, mixed>>
     */
    protected function resultDocs(mixed $results): array
    {
        if (is_array($results) && array_key_exists('results', $results)) {
            $results = $results['results'];
        }

        $docs = $results instanceof Traversable ? iterator_to_array($results) : (array)$results;

        return array_values(array_map(
            static fn(mixed $doc): array => (array)$doc,
            $docs,
        ));
    }

    /**
     * Total count from indexed docs via the `__count` estimate field.
     *
     * @param list<array<string, mixed>> $docs Docs
     * @return int
     */
    protected function countFromDocs(array $docs): int
    {
        if ($docs === []) {
            return 0;
        }

        return (int)($docs[0]['__count'] ?? count($docs));
    }

    /**
     * Whether the named collection exists.
     *
     * @param \MongoDB\Database $database Database
     * @param string $name Collection name
     * @return bool
     */
    protected function collectionExists(MongoDatabase $database, string $name): bool
    {
        $list = iterator_to_array($database->listCollections(['filter' => ['name' => $name]]));

        return $list !== [];
    }

    /**
     * Run an aggregation pipeline against the index collection.
     *
     * Materializes the cursor into a doc list: search pages are small and
     * every caller consumes the full list. Driver boundary seam (overridden
     * in tests — the driver `Cursor` is final and cannot be doubled).
     *
     * @param \MongoDB\Collection $collection Index collection
     * @param list<array<string, mixed>> $pipeline Pipeline
     * @return list<mixed>
     */
    protected function runAggregate(MongoCollection $collection, array $pipeline): array
    {
        return array_values($collection->aggregate($pipeline)->toArray());
    }

    /**
     * List the collection's Atlas Search indexes.
     *
     * Driver boundary seam (overridden in tests — the driver `Cursor` is
     * final and cannot be doubled).
     *
     * @param \MongoDB\Collection $collection Index collection
     * @return iterable<array-key, mixed>
     */
    protected function listSearchIndexes(MongoCollection $collection): iterable
    {
        return $collection->listSearchIndexes(['name' => $this->indexName]);
    }

    /**
     * Wait for an asynchronous Atlas Search index operation.
     *
     * @param \Closure $callback Poll callback
     * @return void
     */
    protected function wait(Closure $callback): void
    {
        $timeout = time() + self::WAIT_TIMEOUT_SEC;
        while (time() < $timeout) {
            if ($callback()) {
                return;
            }

            sleep(1);
        }

        throw new ExploratorException(sprintf(
            'Atlas search index operation timed out after %d seconds.',
            self::WAIT_TIMEOUT_SEC,
        ));
    }
}
