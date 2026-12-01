<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Ignis\Mcp\Tools;

use ArrayIterator;
use Cake\Cache\Cache;
use Cake\Database\Connection as CakeConnection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\SchemaInterface;
use Cake\TestSuite\TestCase;
use Crustum\JsonSchema\JsonSchemaTypeFactory;
use Crustum\JsonSchema\Types\BooleanType;
use Crustum\JsonSchema\Types\StringType;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Database\Schema\Validator;
use Crustum\Mongo\Datasource\SchemaCollectionInterface;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseSchema;
use Mockery;
use Mockery\MockInterface;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Model\CollectionInfo;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Throwable;

/**
 * Tests the Mongo schema/info MCP tool.
 */
#[CoversClass(MongoDatabaseSchema::class)]
class MongoDatabaseSchemaTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Tool::class)) {
            self::markTestSkipped('crustum/mcp not installed');
        }
    }

    /**
     * Connections registered by these tests.
     *
     * @var array<int, string>
     */
    private array $connections = [];

    /**
     * Displaced `mongo` connection state.
     *
     * @var array{config: mixed, alias: string|null}|null
     */
    private ?array $displacedMongo = null;

    /**
     * Displaced `default` cache config.
     *
     * @var mixed
     */
    private mixed $savedDefaultCache = null;

    /**
     * Drop the connections registered by these tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->connections as $name) {
            if (ConnectionManager::getConfig($name) !== null) {
                ConnectionManager::drop($name);
            }
        }

        $this->connections = [];

        $this->restoreMongoConnection();
        $this->restoreDefaultCache();

        parent::tearDown();
    }

    /**
     * Summary mode returns types and estimated counts only.
     *
     * @return void
     */
    public function testSummaryModeReturnsTypesAndCounts(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => [
                'type' => 'collection',
                'count' => 3,
            ],
        ]);
        $this->registerConnection('mongo_info_summary', $connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_summary',
            'summary' => true,
        ])));

        $this->assertSame('mongodb', $data['engine']);
        $this->assertSame('testdb', $data['database']);
        $this->assertSame(
            ['type' => 'collection', 'estimated_document_count' => 3],
            $data['collections']['users'],
        );
    }

    /**
     * Details mode (the default) returns options, validator-derived fields, and indexes.
     *
     * @return void
     */
    public function testDetailsModeReturnsOptionsFieldsAndIndexes(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => [
                'type' => 'collection',
                'count' => 3,
                'options' => ['capped' => false],
                'validator' => [
                    'email' => ['bsonType' => 'string'],
                    'active' => ['bsonType' => 'bool'],
                ],
                'fields' => ['nickname' => 'string'],
                'indexes' => [
                    '_id_' => ['keys' => ['_id' => 1], 'unique' => true],
                    'email_1' => ['keys' => ['email' => 1], 'unique' => true],
                ],
            ],
        ]);
        $this->registerConnection('mongo_info_details', $connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_details',
        ])));

        $userDetails = $data['collections']['users'];

        $this->assertSame('collection', $userDetails['type']);
        $this->assertSame(3, $userDetails['estimated_document_count']);
        $this->assertSame(['capped' => false], $userDetails['options']);
        $this->assertSame(
            ['type', 'estimated_document_count', 'options', 'fields', 'indexes'],
            array_keys($userDetails),
        );
        $this->assertSame(
            [
                'nickname' => 'string',
                'email' => 'string',
                'active' => 'boolean',
                '_id' => 'objectid',
            ],
            $userDetails['fields'],
        );
        $this->assertSame(
            [
                '_id_' => ['keys' => ['_id' => 1], 'unique' => true],
                'email_1' => ['keys' => ['email' => 1], 'unique' => true],
            ],
            $userDetails['indexes'],
        );
    }

    /**
     * Filter matches collection names case-insensitively.
     *
     * @return void
     */
    public function testFilterMatchesSubstringCaseInsensitively(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => 3],
            'Orders' => ['type' => 'collection', 'count' => 1],
        ]);
        $this->registerConnection('mongo_info_filter', $connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_filter',
            'summary' => true,
            'filter' => 'USER',
        ])));

        $this->assertArrayHasKey('users', $data['collections']);
        $this->assertArrayNotHasKey('Orders', $data['collections']);
    }

    /**
     * Non-Mongo connections are rejected.
     *
     * @return void
     */
    public function testNonMongoConnectionReturnsError(): void
    {
        $this->registerConnection('mongo_info_sql', Mockery::mock(CakeConnection::class));

        $response = new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_sql',
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'does not support Mongo inspection',
            (string)$response->content(),
        );
    }

    /**
     * Missing connections surface as schema failures.
     *
     * @return void
     */
    public function testMissingConnectionReturnsError(): void
    {
        $response = new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_ghost',
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'Failed to read database schema:',
            (string)$response->content(),
        );
    }

    /**
     * Count failures fall back to zero instead of failing the tool.
     *
     * @return void
     */
    public function testCountFailureFallsBackToZero(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => new RuntimeException('nope')],
        ]);
        $this->registerConnection('mongo_info_count', $connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_count',
            'summary' => true,
        ])));

        $this->assertSame(0, $data['collections']['users']['estimated_document_count']);
    }

    /**
     * Per-collection failures become error rows instead of failing the tool.
     *
     * @return void
     */
    public function testCollectionDetailsFailureReturnsErrorRow(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => [
                'type' => 'collection',
                'count' => 3,
                'schema' => new RuntimeException('nope'),
            ],
        ]);
        $this->registerConnection('mongo_info_row', $connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_row',
        ])));

        $this->assertSame(
            ['error' => 'Failed to get details for collection [users].'],
            $data['collections']['users'],
        );
    }

    /**
     * The connection defaults to `mongo` like the rest of the plugin.
     *
     * @return void
     */
    public function testDefaultsToMongoConnection(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => 1],
        ]);
        $this->swapMongoConnection($connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'summary' => true,
        ])));

        $this->assertSame(
            ['type' => 'collection', 'estimated_document_count' => 1],
            $data['collections']['users'],
        );
    }

    /**
     * The derived tool name never collides with the Ignis built-in tools.
     *
     * @return void
     */
    public function testToolNameDoesNotCollideWithIgnisBuiltins(): void
    {
        $this->assertSame('mongo-database-schema', new MongoDatabaseSchema()->name());
    }

    /**
     * The input schema describes the summary, database and filter arguments.
     *
     * @return void
     */
    public function testSchemaDescribesInputs(): void
    {
        $schema = new MongoDatabaseSchema()->schema(new JsonSchemaTypeFactory());

        $this->assertSame(['summary', 'database', 'filter'], array_keys($schema));
        $this->assertInstanceOf(BooleanType::class, $schema['summary']);
        $this->assertInstanceOf(StringType::class, $schema['database']);
        $this->assertInstanceOf(StringType::class, $schema['filter']);
    }

    /**
     * An empty database name falls back to `mongo`.
     *
     * @return void
     */
    public function testEmptyDatabaseNameFallsBackToMongo(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => 1],
        ]);
        $this->swapMongoConnection($connection);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => '',
            'summary' => true,
        ])));

        $this->assertSame(
            ['type' => 'collection', 'estimated_document_count' => 1],
            $data['collections']['users'],
        );
    }

    /**
     * A valid cached payload is reused without touching the database.
     *
     * @return void
     */
    public function testCachedInfoIsReused(): void
    {
        $this->useArrayCache();
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => 3],
        ]);
        $this->registerConnection('mongo_info_cached', $connection);

        Cache::pool('default')->set('mongo_mcp_database_info:mongo_info_cached::0', [
            'engine' => 'mongodb',
            'database' => 'cached',
            'collections' => ['users' => 'cached-row'],
        ]);

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_cached',
        ])));

        $this->assertSame('cached', $data['database']);
        $this->assertSame(['users' => 'cached-row'], $data['collections']);
    }

    /**
     * Invalid cached payloads are recomputed and stored.
     *
     * @return void
     */
    public function testInvalidCachedInfoIsRecomputed(): void
    {
        $payloads = [
            'not an array' => 'nope',
            'wrong engine' => ['engine' => 'sql', 'database' => 'x', 'collections' => []],
            'missing keys' => ['engine' => 'mongodb'],
            'non-string database' => ['engine' => 'mongodb', 'database' => 1, 'collections' => []],
            'non-array collections' => ['engine' => 'mongodb', 'database' => 'x', 'collections' => 1],
        ];

        foreach (array_values($payloads) as $index => $payload) {
            $name = 'mongo_info_recompute_' . $index;
            $connection = $this->makeConnection('testdb', [
                'users' => ['type' => 'collection', 'count' => 3],
            ]);
            $this->registerConnection($name, $connection);
            $this->useArrayCache();

            Cache::pool('default')->set('mongo_mcp_database_info:' . $name . '::0', $payload);

            $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
                'database' => $name,
            ])));

            $this->assertSame('testdb', $data['database'], 'Payload: ' . var_export($payload, true));
            $this->assertSame(3, $data['collections']['users']['estimated_document_count']);
        }
    }

    /**
     * Cache backend failures fall back to a live read.
     *
     * @return void
     */
    public function testCacheFailureFallsBackToLiveRead(): void
    {
        $connection = $this->makeConnection('testdb', [
            'users' => ['type' => 'collection', 'count' => 3],
        ]);
        $this->registerConnection('mongo_info_nocache', $connection);
        $this->dropDefaultCache();

        $data = $this->toolJson(new MongoDatabaseSchema()->handle(new Request([
            'database' => 'mongo_info_nocache',
            'summary' => true,
        ])));

        $this->assertSame(3, $data['collections']['users']['estimated_document_count']);
    }

    /**
     * Swap the `default` cache pool for an array backend.
     *
     * Restored in tearDown so the shared suite wiring survives.
     *
     * @return void
     */
    private function useArrayCache(): void
    {
        if ($this->savedDefaultCache === null && Cache::getConfig('default') !== null) {
            $this->savedDefaultCache = Cache::getConfig('default');
        }

        Cache::drop('default');
        Cache::setConfig('default', ['className' => 'Array']);
    }

    /**
     * Drop the `default` cache pool.
     *
     * Restored in tearDown so the shared suite wiring survives.
     *
     * @return void
     */
    private function dropDefaultCache(): void
    {
        if ($this->savedDefaultCache === null && Cache::getConfig('default') !== null) {
            $this->savedDefaultCache = Cache::getConfig('default');
        }

        Cache::drop('default');
    }

    /**
     * Restore the `default` cache pool displaced by these tests.
     *
     * @return void
     */
    private function restoreDefaultCache(): void
    {
        Cache::drop('default');

        if ($this->savedDefaultCache !== null) {
            Cache::setConfig('default', $this->savedDefaultCache);
            $this->savedDefaultCache = null;
        }
    }

    /**
     * Register a connection under a test-only name.
     *
     * @param string $name Connection name
     * @param object $connection Connection instance
     * @return void
     */
    private function registerConnection(string $name, object $connection): void
    {
        if (ConnectionManager::getConfig($name) !== null) {
            ConnectionManager::drop($name);
        }

        ConnectionManager::setConfig($name, fn(): object => $connection);

        $this->connections[] = $name;
    }

    /**
     * Swap the testsuite `mongo` connection (an alias to live `test_mongo`) for a mock.
     *
     * Restored in `tearDown()` so the shared suite wiring survives.
     *
     * @param object $connection Connection instance
     * @return void
     */
    private function swapMongoConnection(object $connection): void
    {
        $aliases = ConnectionManager::aliases();
        $this->displacedMongo = [
            'config' => ConnectionManager::getConfig('mongo'),
            'alias' => $aliases['mongo'] ?? null,
        ];

        if (array_key_exists('mongo', $aliases)) {
            ConnectionManager::dropAlias('mongo');
        }

        if (ConnectionManager::getConfig('mongo') !== null) {
            ConnectionManager::drop('mongo');
        }

        ConnectionManager::setConfig('mongo', fn(): object => $connection);
    }

    /**
     * Restore the testsuite `mongo` connection displaced by `swapMongoConnection()`.
     *
     * @return void
     */
    private function restoreMongoConnection(): void
    {
        if ($this->displacedMongo === null) {
            return;
        }

        if (ConnectionManager::getConfig('mongo') !== null) {
            ConnectionManager::drop('mongo');
        }

        if ($this->displacedMongo['config'] !== null) {
            ConnectionManager::setConfig('mongo', $this->displacedMongo['config']);
        }

        if ($this->displacedMongo['alias'] !== null) {
            ConnectionManager::alias($this->displacedMongo['alias'], 'mongo');
        }

        $this->displacedMongo = null;
    }

    /**
     * Decode a successful tool response.
     *
     * @param \Crustum\Mcp\Response $response Tool response
     * @return array<string, mixed> Decoded payload
     */
    private function toolJson(Response $response): array
    {
        $this->assertFalse($response->isError(), 'Tool response: ' . $response->content());

        $decoded = json_decode((string)$response->content(), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    /**
     * Build a mocked Mongo connection from collection specs.
     *
     * @param string $dbName Database name
     * @param array<string, array{type: string, options?: array<string, mixed>, count?: int|\Throwable, validator?: array<string, array<string, mixed>>, fields?: array<string, string>, indexes?: array<string, array{keys: array<string, mixed>, unique: bool}>, schema?: \Throwable}> $specs Collection specs keyed by name
     * @return \Crustum\Mongo\Database\Connection&MockInterface Mocked connection
     */
    private function makeConnection(string $dbName, array $specs): Connection&MockInterface
    {
        $infos = [];
        $collections = [];
        $schemas = [];

        foreach ($specs as $name => $spec) {
            $info = Mockery::mock(CollectionInfo::class);
            $info->shouldReceive('getName')->andReturn($name);
            $info->shouldReceive('getType')->andReturn($spec['type']);
            $info->shouldReceive('getOptions')->andReturn($spec['options'] ?? []);
            $infos[] = $info;

            $collections[$name] = $this->makeCollection($spec);

            if (($spec['schema'] ?? null) instanceof Throwable) {
                $schemas[$name] = $spec['schema'];
            } else {
                $schemas[$name] = $this->makeCollectionSchema($name, $spec);
            }
        }

        $database = Mockery::mock(Database::class);
        $database->shouldReceive('getDatabaseName')->andReturn($dbName);
        $database->shouldReceive('listCollections')->andReturn(new ArrayIterator($infos));
        $database->shouldReceive('getCollection')->andReturnUsing(
            fn(string $name): Collection => $collections[$name],
        );

        $schemaCollection = Mockery::mock(SchemaCollectionInterface::class);
        $schemaCollection->shouldReceive('describe')->andReturnUsing(
            function (string $name) use ($schemas): SchemaInterface {
                $schema = $schemas[$name];

                if ($schema instanceof Throwable) {
                    throw $schema;
                }

                return $schema;
            },
        );

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDatabase')->andReturn($database);
        $connection->shouldReceive('getSchemaCollection')->andReturn($schemaCollection);

        return $connection;
    }

    /**
     * Build a mocked Mongo collection from one spec.
     *
     * @param array{type: string, options?: array<string, mixed>, count?: int|\Throwable} $spec Collection spec
     * @return \MongoDB\Collection&MockInterface Mocked collection
     */
    private function makeCollection(array $spec): Collection&MockInterface
    {
        $collection = Mockery::mock(Collection::class);

        $count = $spec['count'] ?? 0;

        if ($count instanceof Throwable) {
            $collection->shouldReceive('estimatedDocumentCount')->andThrow($count);
        } else {
            $collection->shouldReceive('estimatedDocumentCount')->andReturn($count);
        }

        return $collection;
    }

    /**
     * Build a real collection schema from one spec.
     *
     * Types resolve through the same validator-driven `typeMap()` the ODM builds on.
     *
     * @param string $name Collection name
     * @param array{validator?: array<string, array<string, mixed>>, fields?: array<string, string>, indexes?: array<string, array{keys: array<string, mixed>, unique: bool}>} $spec Collection spec
     * @return \Crustum\Mongo\Database\Schema\CollectionSchema Collection schema
     */
    private function makeCollectionSchema(string $name, array $spec): CollectionSchema
    {
        $schema = new CollectionSchema($name);

        if (isset($spec['validator'])) {
            $schema->setValidator(new Validator(['properties' => $spec['validator']]));
        }

        foreach ($spec['fields'] ?? [] as $field => $type) {
            $schema->setFieldType($field, $type);
        }

        foreach ($spec['indexes'] ?? [] as $indexName => $indexSpec) {
            $schema->addIndex($indexName, [
                'key' => $indexSpec['keys'],
                'unique' => $indexSpec['unique'],
            ]);
        }

        return $schema;
    }
}
