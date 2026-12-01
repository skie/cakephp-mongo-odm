<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Explorator;

use ArrayIterator;
use Cake\Collection\CollectionInterface;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Entity;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crustum\Explorator\Builder;
use Crustum\Explorator\Engine\Engine;
use Crustum\Explorator\EngineManager;
use Crustum\Explorator\Support\RemoveableExploratorCollection;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Explorator\AtlasSearchEngine;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use Mockery;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\BulkWriteResult;
use MongoDB\Collection as MongoCollection;
use MongoDB\Database as MongoDatabase;
use MongoDB\DeleteResult;
use MongoDB\Model\CollectionInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Entity\ExploratorCustomKey;
use TestApp\Model\Table\ExploratorCustomKeysTable;
use TestApp\Model\Table\ExploratorSameNamespacesTable;
use Throwable;

/**
 * Unit tests for the Atlas Search Explorator engine.
 *
 * No server, no Atlas: the driver collection is a PHPUnit double, and the
 * final driver `Cursor` is bypassed through the engine's driver-boundary
 * seams (`runAggregate`, `listSearchIndexes`, `collectionExists`) overridden
 * in a test subclass. Captured pipelines/bulk ops carry the shape assertions.
 */
#[CoversClass(AtlasSearchEngine::class)]
class AtlasSearchEngineTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Engine::class)) {
            self::markTestSkipped('crustum/explorator not installed');
        }
    }

    /**
     * Make an entity carrying Explorator hooks.
     *
     * @param array<string, mixed> $data Entity data
     * @param string $source Source alias
     * @return \Cake\ORM\Entity
     */
    protected function makeEntity(array $data, string $source = 'AtlasProbes'): Entity
    {
        $entity = new class ($data) extends Entity {
            /**
             * @var array<string, mixed>
             */
            protected array $exploratorMetadata = [];

            /**
             * @return array<string, mixed>
             */
            public function toSearchableArray(): array
            {
                $data = $this->toArray();
                unset($data['_id']);

                return array_merge($data, $this->exploratorMetadata);
            }

            /**
             * @return array<string, mixed>
             */
            public function exploratorMetadata(): array
            {
                return $this->exploratorMetadata;
            }

            /**
             * @param string $key Metadata key
             * @param mixed $value Metadata value
             * @return $this
             */
            public function withExploratorMetadata(string $key, mixed $value): static
            {
                $this->exploratorMetadata[$key] = $value;

                return $this;
            }

            /**
             * @return mixed
             */
            public function getExploratorKey(): mixed
            {
                return $this->get('_id');
            }

            /**
             * Mark the entity as soft-deleted.
             *
             * Mirrors `SearchableEntityTrait::pushSoftDeleteMetadata()`: the
             * flag key uses a double underscore prefix.
             *
             * @return void
             */
            public function pushSoftDeleteMetadata(): void
            {
                $this->exploratorMetadata['__soft_deleted'] = true;
            }

            /**
             * @return string
             */
            public function getExploratorKeyName(): string
            {
                return '_id';
            }
        };
        $entity->setSource($source);

        return $entity;
    }

    /**
     * Make an entity with an empty searchable payload.
     *
     * @param string $id Explorator key
     * @return \Cake\ORM\Entity
     */
    protected function makeEmptyEntity(string $id): Entity
    {
        $entity = new class (['_id' => $id]) extends Entity {
            /**
             * @return array<string, mixed>
             */
            public function toSearchableArray(): array
            {
                return [];
            }

            /**
             * @return mixed
             */
            public function getExploratorKey(): mixed
            {
                return $this->get('_id');
            }
        };
        $entity->setSource('AtlasProbes');

        return $entity;
    }

    /**
     * Make a hook-carrier table (never touches SQL).
     *
     * @param list<object> $models Models returned by hydration
     * @param string $index Index collection name
     * @return \Cake\ORM\Table
     */
    protected function makeTable(array $models = [], string $index = 'atlas_probe_index'): Table
    {
        $table = new class (['alias' => 'AtlasProbes', 'table' => 'atlas_probes']) extends Table {
            /**
             * @var list<object>
             */
            public array $models = [];

            /**
             * @var string
             */
            public string $index = 'atlas_probe_index';

            /**
             * @return string
             */
            public function searchableAs(): string
            {
                return $this->index;
            }

            /**
             * @return string
             */
            public function indexableAs(): string
            {
                return $this->index;
            }

            /**
             * @return string
             */
            public function getExploratorKeyName(): string
            {
                return '_id';
            }

            /**
             * @param \Crustum\Explorator\Builder $builder Search builder
             * @param list<mixed> $ids Explorator keys
             * @return \Cake\Collection\CollectionInterface
             */
            public function getExploratorModelsByIds(Builder $builder, array $ids): CollectionInterface
            {
                return collection($this->models);
            }
        };
        $table->models = $models;
        $table->index = $index;

        return $table;
    }

    /**
     * Make a table locator holding the carrier table.
     *
     * @param \Cake\ORM\Table $table Carrier table
     * @param string $alias Alias
     * @return \Cake\ORM\Locator\LocatorInterface
     */
    protected function locatorWith(Table $table, string $alias = 'AtlasProbes'): LocatorInterface
    {
        $locator = new TableLocator();
        $locator->set($alias, $table);

        return $locator;
    }

    /**
     * Make a database double selecting the given collection.
     *
     * @param \MongoDB\Collection $collection Mongo collection double
     * @return \MongoDB\Database
     */
    protected function databaseWith(MongoCollection $collection): MongoDatabase
    {
        $database = $this->createStub(MongoDatabase::class);
        $database->method('selectCollection')->willReturn($collection);

        return $database;
    }

    /**
     * Make an engine wired to a mocked collection.
     *
     * @param \MongoDB\Collection $collection Mongo collection double
     * @param bool $softDelete Soft delete flag
     * @return \Crustum\Mongo\Explorator\AtlasSearchEngine
     */
    protected function makeEngine(MongoCollection $collection, bool $softDelete = false): AtlasSearchEngine
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($this->databaseWith($collection));

        return new AtlasSearchEngine($connection, $softDelete);
    }

    /**
     * Make a search engine with faked aggregate/indexes seams.
     *
     * @param \MongoDB\Collection|null $collection Mongo collection double
     * @return AtlasSearchEngineFake
     */
    protected function makeSearchEngine(?MongoCollection $collection = null): AtlasSearchEngineFake
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn(
            $this->databaseWith($collection ?? $this->createStub(MongoCollection::class)),
        );

        return new AtlasSearchEngineFake($connection);
    }

    /**
     * Empty update performs no I/O.
     *
     * @return void
     */
    public function testUpdateEmptyDoesNothing(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('getDatabase');

        new AtlasSearchEngine($connection)->update([]);

        $this->assertTrue(true);
    }

    /**
     * Update issues upsert bulk ops with serialized payloads.
     *
     * @return void
     */
    public function testUpdateBulkUpserts(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $engine = $this->makeEngine($collection);
        $engine->setTableLocator($this->locatorWith($this->makeTable()));
        $engine->update([$this->makeEntity(['_id' => 'a1', 'title' => 'hello'])]);

        $this->assertCount(1, $captured);
        $op = $captured[0]['updateOne'];
        $this->assertSame(['_id' => 'a1'], $op[0]);
        $this->assertSame(['title' => 'hello'], $op[1]['$set']);
        $this->assertSame(['upsert' => true], $op[2]);
    }

    /**
     * Empty searchable payload becomes a deleteOne op.
     *
     * @return void
     */
    public function testUpdateEmptyPayloadDeletes(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $this->makeEngine($collection)->update([$this->makeEmptyEntity('gone')]);

        $this->assertCount(1, $captured);
        $this->assertArrayHasKey('deleteOne', $captured[0]);
        $this->assertSame(['_id' => 'gone'], $captured[0]['deleteOne'][0]);
    }

    /**
     * Delete removes by `_id` list.
     *
     * @return void
     */
    public function testDeleteByIds(): void
    {
        $captured = null;
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('deleteMany')->willReturnCallback(function (array $filter) use (&$captured): DeleteResult {
            $captured = $filter;

            return $this->createStub(DeleteResult::class);
        });

        $this->makeEngine($collection)->delete([
            $this->makeEntity(['_id' => 'a1', 'title' => 'x']),
            $this->makeEntity(['_id' => 'a2', 'title' => 'y']),
        ]);

        $this->assertSame(['_id' => ['$in' => ['a1', 'a2']]], $captured);
    }

    /**
     * Delete of an empty list performs no I/O.
     *
     * @return void
     */
    public function testDeleteEmptyDoesNothing(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('deleteMany');

        $this->makeEngine($collection)->delete([]);

        $this->assertTrue(true);
    }

    /**
     * Delete handles the removable queue collection.
     *
     * @return void
     */
    public function testDeleteRemovableCollection(): void
    {
        $captured = null;
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('deleteMany')->willReturnCallback(function (array $filter) use (&$captured): DeleteResult {
            $captured = $filter;

            return $this->createStub(DeleteResult::class);
        });

        $engine = $this->makeEngine($collection);
        $engine->setTableLocator($this->locatorWith($this->makeTable()));
        $engine->delete(RemoveableExploratorCollection::fromEntities([
            $this->makeEntity(['_id' => 'a9', 'title' => 'x']),
        ]));

        $this->assertSame(['_id' => ['$in' => ['a9']]], $captured);
    }

    /**
     * Flush deletes everything from the index collection.
     *
     * @return void
     */
    public function testFlush(): void
    {
        $captured = null;
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('deleteMany')->willReturnCallback(function (array $filter) use (&$captured): DeleteResult {
            $captured = $filter;

            return $this->createStub(DeleteResult::class);
        });

        $this->makeEngine($collection)->flush($this->makeTable());

        $this->assertSame([], $captured);
    }

    /**
     * Search builds the Atlas compound pipeline via the Database layer.
     *
     * @return void
     */
    public function testSearchPipelineShape(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);
        $engine->fakeDocs = [['_id' => 'a1', 'title' => 'hello mongo', '__count' => 7]];

        $table = $this->makeTable();
        $builder = new Builder($table, 'mongo')->where('status', 'active')->whereIn('tag', ['x'])->take(10);

        $results = $engine->search($builder);

        $this->assertSame(7, $results['total']);
        $this->assertCount(1, $results['results']);

        $captured = $engine->capturedPipeline;
        $search = $captured[0]['$search'];
        $this->assertSame('explorator', $search['index']);
        $this->assertSame(['type' => 'lowerBound'], $search['count']);

        $compound = $search['compound'];
        $this->assertSame(1, $compound['minimumShouldMatch']);
        $this->assertSame(
            ['query' => 'mongo', 'path' => ['wildcard' => '*']],
            array_intersect_key($compound['should'][0]['text'], ['query' => 1, 'path' => 1]),
        );
        $this->assertSame(['maxEdits' => 2], $compound['should'][0]['text']['fuzzy']);
        $this->assertSame('mongo*', $compound['should'][1]['wildcard']['query']);
        $this->assertSame(
            [
                ['equals' => ['path' => 'status', 'value' => 'active']],
                ['in' => ['path' => 'tag', 'value' => ['x']]],
            ],
            $compound['filter'],
        );

        $this->assertSame(['$addFields' => ['__count' => '$$SEARCH_META.count.lowerBound']], $captured[1]);
        $this->assertSame(['$limit' => 10], $captured[2]);
    }

    /**
     * Where-not-in constraints become compound mustNot clauses.
     *
     * @return void
     */
    public function testSearchWhereNotIn(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);

        $builder = new Builder($this->makeTable(), 'mongo')->whereNotIn('status', ['archived']);

        $results = $engine->search($builder);

        $this->assertSame(0, $results['total']);
        $mustNot = $engine->capturedPipeline[0]['$search']['compound']['mustNot'];
        $this->assertSame([['in' => ['path' => 'status', 'value' => ['archived']]]], $mustNot);
    }

    /**
     * Sorting by score and _score together is rejected before any I/O.
     *
     * @return void
     */
    public function testSearchRejectsScoreConflict(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('getDatabase');

        $builder = new Builder($this->makeTable(), 'mongo')
            ->orderBy('_score', 'desc')
            ->orderBy('score', 'desc');

        $this->expectException(InvalidArgumentException::class);
        new AtlasSearchEngine($connection)->search($builder);
    }

    /**
     * Ascending _score sort is rejected before any I/O.
     *
     * @return void
     */
    public function testSearchRejectsAscendingScore(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('getDatabase');

        $builder = new Builder($this->makeTable(), 'mongo')->orderBy('_score', 'asc');

        $this->expectException(InvalidArgumentException::class);
        new AtlasSearchEngine($connection)->search($builder);
    }

    /**
     * _score maps to the searchScore meta sort.
     *
     * @return void
     */
    public function testSearchScoreSort(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);

        $builder = new Builder($this->makeTable(), 'mongo')
            ->orderBy('_score', 'desc')
            ->orderBy('title', 'asc');

        $engine->search($builder);

        $sort = $engine->capturedPipeline[0]['$search']['sort'];
        $this->assertSame(['$meta' => 'searchScore'], $sort['score']);
        $this->assertSame(1, $sort['title']);
    }

    /**
     * Paginate clones the builder and applies offset.
     *
     * @return void
     */
    public function testPaginateOffset(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);

        $builder = new Builder($this->makeTable(), 'mongo');
        $engine->paginate($builder, 10, 3);

        $this->assertNull($builder->limit);
        $this->assertSame(['$skip' => 20], $engine->capturedPipeline[2]);
        $this->assertSame(['$limit' => 10], $engine->capturedPipeline[3]);
    }

    /**
     * The callback hatch bypasses the pipeline.
     *
     * @return void
     */
    public function testSearchCallback(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('aggregate');

        $table = $this->makeTable();
        $builder = new Builder($table, 'mongo', fn(): mixed => new ArrayIterator([['_id' => 'c1']]));

        $engine = $this->makeSearchEngine($collection);
        $results = $engine->search($builder);

        $this->assertSame([], $engine->capturedPipeline);
        $this->assertSame([['_id' => 'c1']], $results['results']);
        $this->assertSame(1, $results['total']);
    }

    /**
     * mapIds plucks `_id` values.
     *
     * @return void
     */
    public function testMapIds(): void
    {
        $engine = $this->makeEngine($this->createStub(MongoCollection::class));

        $ids = $engine->mapIds(['results' => [['_id' => 'a1'], ['_id' => 'a2']], 'total' => 2]);

        $this->assertSame(['a1', 'a2'], $ids->toList());
    }

    /**
     * mapIdsFrom plucks a named key.
     *
     * @return void
     */
    public function testMapIdsFrom(): void
    {
        $engine = $this->makeEngine($this->createStub(MongoCollection::class));

        $ids = $engine->mapIdsFrom(['results' => [['custom' => 'x'], ['custom' => 'y']], 'total' => 2], 'custom');

        $this->assertSame(['x', 'y'], $ids->toList());
    }

    /**
     * map() restores search order and attaches `_` metadata.
     *
     * @return void
     */
    public function testMapOrderAndMetadata(): void
    {
        $first = $this->makeEntity(['_id' => 'a1', 'title' => 'one']);
        $second = $this->makeEntity(['_id' => 'a2', 'title' => 'two']);
        $table = $this->makeTable([$second, $first]);

        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($table, 'q'),
            ['results' => [
                ['_id' => 'a1', '_score' => 2.5],
                ['_id' => 'a2', '_score' => 1.5],
            ], 'total' => 2],
        );

        $list = $mapped->toList();
        $this->assertSame(['a1', 'a2'], [$list[0]->get('_id'), $list[1]->get('_id')]);
        $this->assertSame(['_score' => 2.5], $list[0]->exploratorMetadata());
        $this->assertArrayNotHasKey('_id', $list[0]->exploratorMetadata());
    }

    /**
     * map() drops stale ids missing from storage.
     *
     * @return void
     */
    public function testMapDropsStale(): void
    {
        $table = $this->makeTable([$this->makeEntity(['_id' => 'a1', 'title' => 'one'])]);

        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($table, 'q'),
            ['results' => [['_id' => 'a1'], ['_id' => 'stale']], 'total' => 2],
        );

        $this->assertCount(1, $mapped);
    }

    /**
     * map() of empty results is an empty result set.
     *
     * @return void
     */
    public function testMapEmpty(): void
    {
        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($this->makeTable(), 'q'),
            ['results' => [], 'total' => 0],
        );

        $this->assertCount(0, $mapped);
    }

    /**
     * lazyMap() mirrors map() as a collection.
     *
     * @return void
     */
    public function testLazyMap(): void
    {
        $table = $this->makeTable([$this->makeEntity(['_id' => 'a1', 'title' => 'one'])]);

        $lazy = $this->makeEngine($this->createStub(MongoCollection::class))->lazyMap(
            new Builder($table, 'q'),
            ['results' => [['_id' => 'a1']], 'total' => 1],
        );

        $this->assertSame(['a1'], $lazy->extract('_id')->toList());
    }

    /**
     * getTotalCount() prefers the explicit total.
     *
     * @return void
     */
    public function testGetTotalCount(): void
    {
        $engine = $this->makeEngine($this->createStub(MongoCollection::class));

        $this->assertSame(7, $engine->getTotalCount(['results' => [], 'total' => 7]));
        $this->assertSame(3, $engine->getTotalCount([['_id' => 'a', '__count' => 3]]));
        $this->assertSame(0, $engine->getTotalCount([]));
    }

    /**
     * serialize() converts dates, iterators and nested arrays.
     *
     * @return void
     */
    public function testSerialize(): void
    {
        $date = new DateTimeImmutable('2026-01-02 03:04:05', new DateTimeZone('UTC'));

        $converted = AtlasSearchEngine::serialize($date);
        $this->assertInstanceOf(UTCDateTime::class, $converted);

        $nested = AtlasSearchEngine::serialize([
            'when' => $date,
            'tags' => new ArrayIterator(['a', 'b']),
            'count' => 3,
        ]);
        $this->assertInstanceOf(UTCDateTime::class, $nested['when']);
        $this->assertSame(['a', 'b'], $nested['tags']);
        $this->assertSame(3, $nested['count']);

        $id = new ObjectId();
        $this->assertSame($id, AtlasSearchEngine::serialize($id));
    }

    /**
     * Indexing into the model's own collection is rejected.
     *
     * @return void
     */
    public function testSeparateCollectionGuard(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('bulkWrite');

        $engine = $this->makeEngine($collection);
        $engine->setTableLocator($this->locatorWith($this->makeTable([], 'atlas_probes')));

        $this->expectException(LogicException::class);
        $engine->update([$this->makeEntity(['_id' => 'a1', 'title' => 'x'])]);
    }

    /**
     * Writes go to indexableAs(), reads to searchableAs().
     *
     * Uses the real `ExploratorCustomKeysTable` fixture (distinct search vs
     * index names, custom key name) with a database double recording the
     * selected collection names.
     *
     * @return void
     */
    public function testCustomNamesRouting(): void
    {
        $selected = [];
        $collection = $this->createStub(MongoCollection::class);
        $database = $this->createStub(MongoDatabase::class);
        $database->method('selectCollection')->willReturnCallback(
            function (string $name) use (&$selected, $collection): MongoCollection {
                $selected[] = $name;

                return $collection;
            },
        );

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        $table = new ExploratorCustomKeysTable(['alias' => 'ExploratorCustomKeys']);

        $engine = new AtlasSearchEngineFake($connection);
        $engine->fakeDocs = [['_id' => 'key_7', '__count' => 1]];
        $engine->setTableLocator($this->locatorWith($table, 'ExploratorCustomKeys'));

        $entity = new ExploratorCustomKey(['id' => 7, 'title' => 'custom routed']);
        $entity->setSource('ExploratorCustomKeys');

        $engine->update([$entity]);

        $results = $engine->search(new Builder($table, 'custom'));

        $this->assertSame(
            ['explorator_custom_indexable', 'explorator_custom_searchable'],
            $selected,
        );
        $this->assertSame('key_7', $results['results'][0]['_id']);
    }

    /**
     * The same-namespace fixture table trips the collection guard.
     *
     * @return void
     */
    public function testSameNamespaceFixtureGuard(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('bulkWrite');

        $engine = $this->makeEngine($collection);
        $table = new ExploratorSameNamespacesTable(['alias' => 'ExploratorSameNamespaces']);
        $engine->setTableLocator($this->locatorWith($table, 'ExploratorSameNamespaces'));

        $entity = new Entity(['id' => 1, 'name' => 'test']);
        $entity->setSource('ExploratorSameNamespaces');

        $this->expectException(LogicException::class);
        $engine->update([$entity]);
    }

    /**
     * createIndex() validates the definition mapping key.
     *
     * @return void
     */
    public function testCreateIndexRejectsInvalidDefinition(): void
    {
        $engine = $this->makeEngine($this->createStub(MongoCollection::class));

        $this->expectException(InvalidArgumentException::class);
        $engine->createIndex('probe', ['definition' => ['no_mappings' => true], 'wait' => false]);
    }

    /**
     * createIndex() ensures the collection and waits for READY.
     *
     * @return void
     */
    public function testCreateIndex(): void
    {
        $created = [];
        $database = $this->createStub(MongoDatabase::class);
        $database->method('createCollection')->willReturnCallback(function (string $name) use (&$created): array {
            $created[] = $name;

            return ['ok' => 1.0];
        });

        $indexArgs = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('createSearchIndex')->willReturnCallback(
            function (array $definition, array $options) use (&$indexArgs): string {
                $indexArgs = [$definition, $options];

                return 'explorator';
            },
        );
        $database->method('selectCollection')->willReturn($collection);

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        $engine = $this->makeSearchEngine();
        $engine->fakeExists = false;
        $engine->fakeIndexes = [['status' => 'READY']];
        $engine->withConnection($connection);

        $result = $engine->createIndex('probe', ['wait' => true]);

        $this->assertSame(['probe'], $created);
        $this->assertSame(['mappings' => ['dynamic' => true]], $indexArgs[0]);
        $this->assertSame(['name' => 'explorator'], $indexArgs[1]);
        $this->assertSame('explorator', $result);
    }

    /**
     * createIndex() skips collection creation when it exists.
     *
     * @return void
     */
    public function testCreateIndexExistingCollection(): void
    {
        $database = $this->createMock(MongoDatabase::class);
        $database->expects($this->never())->method('createCollection');

        $collection = $this->createStub(MongoCollection::class);
        $collection->method('createSearchIndex')->willReturn('explorator');
        $database->method('selectCollection')->willReturn($collection);

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        $engine = $this->makeSearchEngine();
        $engine->fakeExists = true;
        $engine->withConnection($connection);

        $engine->createIndex('probe', ['wait' => false]);
        $this->assertTrue(true);
    }

    /**
     * deleteIndex() drops the index collection.
     *
     * @return void
     */
    public function testDeleteIndex(): void
    {
        $dropped = [];
        $database = $this->createStub(MongoDatabase::class);
        $database->method('dropCollection')->willReturnCallback(function (string $name) use (&$dropped): array {
            $dropped[] = $name;

            return ['ok' => 1.0];
        });

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        new AtlasSearchEngine($connection)->deleteIndex('probe');

        $this->assertSame(['probe'], $dropped);
    }

    /**
     * The engine registers as a custom Explorator driver.
     *
     * @return void
     */
    public function testEngineManagerExtend(): void
    {
        $engine = $this->makeEngine($this->createStub(MongoCollection::class));

        $manager = new EngineManager();
        $manager->extend('atlas', static fn(): AtlasSearchEngine => $engine);

        $this->assertSame($engine, $manager->engine('atlas'));
    }

    /**
     * The engine exposes its connection.
     *
     * @return void
     */
    public function testGetConnection(): void
    {
        $connection = $this->createStub(Connection::class);
        $engine = new AtlasSearchEngine($connection);

        $this->assertSame($connection, $engine->getConnection());
    }

    /**
     * Soft deletes push metadata and upsert through the index collection.
     *
     * @return void
     */
    public function testUpdateSoftDelete(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $plain = $this->makeTable();
        $table = Mockery::mock($plain);
        $table->shouldReceive('hasBehavior')->with('SoftDelete')->andReturn(true);

        $engine = $this->makeEngine($collection, true);
        $engine->setTableLocator($this->locatorWith($table));

        $entity = $this->makeEntity(['_id' => 's1', 'title' => 'x']);
        $entity->pushSoftDeleteMetadata();

        $engine->update([$entity]);

        $this->assertCount(1, $captured);
        $this->assertSame(['_id' => 's1'], $captured[0]['updateOne'][0]);
        $this->assertTrue($captured[0]['updateOne'][1]['$set']['__soft_deleted']);
    }

    /**
     * Soft delete tracking is skipped without the behavior.
     *
     * @return void
     */
    public function testUpdateWithoutSoftDeleteBehavior(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $engine = $this->makeEngine($collection, true);
        $engine->setTableLocator($this->locatorWith($this->makeTable()));

        $engine->update([$this->makeEntity(['_id' => 's2', 'title' => 'y'])]);

        $this->assertCount(1, $captured);
        $this->assertArrayNotHasKey('__soft_deleted', $captured[0]['updateOne'][1]['$set']);
    }

    /**
     * Entities without a source table skip soft delete handling.
     *
     * @return void
     */
    public function testUpdateWithoutSourceSkipsSoftDelete(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $engine = $this->makeEngine($collection, true);
        $engine->update([new Entity(['id' => 'x9', 'title' => 't'])]);

        $this->assertCount(1, $captured);
        $this->assertSame(['_id' => 'x9'], $captured[0]['updateOne'][0]);
    }

    /**
     * Entities without a searchable payload use plain array conversion.
     *
     * @return void
     */
    public function testUpdatePlainEntity(): void
    {
        $captured = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('bulkWrite')->willReturnCallback(function (array $bulk) use (&$captured): BulkWriteResult {
            $captured = $bulk;

            return $this->createStub(BulkWriteResult::class);
        });

        $this->makeEngine($collection)->update([new Entity(['id' => 'x1', 'title' => 't'])]);

        $this->assertCount(1, $captured);
        $this->assertSame(['_id' => 'x1'], $captured[0]['updateOne'][0]);
    }

    /**
     * Delete of an empty removable collection performs no I/O.
     *
     * @return void
     */
    public function testDeleteEmptyRemovableCollectionDoesNothing(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('deleteMany');

        $this->makeEngine($collection)->delete(RemoveableExploratorCollection::fromEntities([]));

        $this->assertTrue(true);
    }

    /**
     * A callback returning the results envelope skips pipeline building.
     *
     * @return void
     */
    public function testSearchCallbackResultsEnvelope(): void
    {
        $collection = $this->createMock(MongoCollection::class);
        $collection->expects($this->never())->method('aggregate');

        $builder = new Builder($this->makeTable(), 'mongo', static fn(): array => [
            'results' => [['_id' => 'c9']],
            'total' => 5,
        ]);

        $engine = $this->makeSearchEngine($collection);
        $results = $engine->search($builder);

        $this->assertSame([['_id' => 'c9']], $results['results']);
        $this->assertSame(5, $results['total']);
        $this->assertSame([], $engine->capturedPipeline);
    }

    /**
     * Soft-delete flags are cast to bool in filters.
     *
     * @return void
     */
    public function testSearchSoftDeleteFilter(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);
        $engine->fakeDocs = [['_id' => 'a1']];

        $builder = new Builder($this->makeTable(), 'mongo');
        $builder->where('__soft_deleted', true);

        $engine->search($builder);

        $encoded = json_encode($engine->capturedPipeline);
        $this->assertIsString($encoded);
        $this->assertStringContainsString('__soft_deleted', $encoded);
    }

    /**
     * Non-score sorts map to direction values.
     *
     * @return void
     */
    public function testSearchPlainSort(): void
    {
        $collection = $this->createStub(MongoCollection::class);

        $engine = $this->makeSearchEngine($collection);
        $engine->fakeDocs = [['_id' => 'a1']];
        $engine->search(new Builder($this->makeTable(), 'mongo')->orderBy('title', 'desc'));

        $this->assertSame(['title' => -1], $engine->capturedPipeline[0]['$search']['sort']);
    }

    /**
     * map() of documents without ids is empty.
     *
     * @return void
     */
    public function testMapDropsDocumentsWithoutIds(): void
    {
        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($this->makeTable(), 'q'),
            ['results' => [['title' => 'no id']], 'total' => 1],
        );

        $this->assertCount(0, $mapped);
    }

    /**
     * map() falls back to find() for tables without explorator hooks.
     *
     * @return void
     */
    public function testMapFallsBackToFind(): void
    {
        $table = new Table(['alias' => 'NoHooks', 'table' => 'orders', 'connection' => ConnectionManager::get('test')]);

        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($table, 'q'),
            ['results' => [['_id' => 999999999]], 'total' => 1],
        );

        $this->assertCount(0, $mapped);
    }

    /**
     * map() orders ObjectId hits through the string position keys.
     *
     * @return void
     */
    public function testMapObjectIds(): void
    {
        $first = new ObjectId();
        $second = new ObjectId();
        $table = $this->makeTable([
            new Entity(['_id' => $first]),
            new Entity(['_id' => $second]),
        ]);

        $mapped = $this->makeEngine($this->createStub(MongoCollection::class))->map(
            new Builder($table, 'q'),
            ['results' => [['_id' => $second], ['_id' => $first]], 'total' => 2],
        );

        $list = $mapped->toList();
        $this->assertCount(2, $list);
        $this->assertSame([(string)$second, (string)$first], [$list[0]->get('_id') . '', $list[1]->get('_id') . '']);
    }

    /**
     * flush() with a plain name or table resolves the default index.
     *
     * @return void
     */
    public function testFlushVariants(): void
    {
        $deleted = [];
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('deleteMany')->willReturnCallback(function (array $filter) use (&$deleted): DeleteResult {
            $deleted[] = $filter;

            return $this->createStub(DeleteResult::class);
        });

        $engine = $this->makeEngine($collection);
        $engine->flush('plain_index');

        $this->assertSame([[]], $deleted);

        $table = new Table(['alias' => 'NoHooks', 'table' => 'orders', 'connection' => ConnectionManager::get('test')]);
        $this->expectException(LogicException::class);
        $engine->flush($table);
    }

    /**
     * createIndex() waits through a building state into ready.
     *
     * @return void
     */
    public function testCreateIndexWaitsForReady(): void
    {
        $database = $this->createMock(MongoDatabase::class);
        $database->expects($this->never())->method('createCollection');

        $collection = $this->createStub(MongoCollection::class);
        $collection->method('createSearchIndex')->willReturn('explorator');
        $database->method('selectCollection')->willReturn($collection);

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        $engine = $this->makeSearchEngine();
        $engine->fakeExists = true;
        $engine->queuedIndexStates = [[['status' => 'BUILDING']], [['status' => 'READY']]];
        $engine->withConnection($connection);

        $this->assertSame('explorator', $engine->createIndex('probe', ['wait' => true]));
    }

    /**
     * Driver seams run against a live MongoDB.
     *
     * @return void
     */
    public function testLiveDriverSeams(): void
    {
        try {
            ConnectionManager::get('test_mongo')->getDatabase()->command(['ping' => 1]);
        } catch (Throwable $throwable) {
            $this->markTestSkipped('Live MongoDB (test_mongo) is not available: ' . $throwable->getMessage());
        }

        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);
        $database = $connection->getDatabase();
        $database->selectCollection('th_probe_seam')->insertOne(['_id' => 1]);

        try {
            $engine = new AtlasSearchEngineFake($connection);

            $docs = $engine->probeRunAggregate($database, 'th_probe_seam', []);
            $this->assertCount(1, $docs);

            $this->assertTrue($engine->probeCollectionExists($database, 'th_probe_seam'));
            $this->assertFalse($engine->probeCollectionExists($database, 'th_probe_missing_xyz'));
        } finally {
            $database->dropCollection('th_probe_seam');
        }
    }

    /**
     * The base driver seam lists indexes through the driver.
     *
     * Uses a stubbed driver collection: the seam itself only adapts the
     * cursor to an iterable, so no Atlas features are exercised.
     *
     * @return void
     */
    public function testBaseListSearchIndexes(): void
    {
        $collection = $this->createStub(MongoCollection::class);
        $collection->method('createSearchIndex')->willReturn('explorator');
        $collection->method('listSearchIndexes')->willReturn(new ArrayIterator([
            ['status' => 'READY', 'name' => 'explorator'],
        ]));

        $database = $this->createStub(MongoDatabase::class);
        $database->method('listCollections')->willReturn(new ArrayIterator([$this->createStub(CollectionInfo::class)]));
        $database->method('selectCollection')->willReturn($collection);

        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabase')->willReturn($database);

        $engine = new AtlasSearchEngine($connection);

        $this->assertSame('explorator', $engine->createIndex('probe', ['wait' => true]));
    }
}
