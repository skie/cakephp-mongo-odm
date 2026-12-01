<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Ignis\Mcp\Tools;

use Cake\Database\Connection as CakeConnection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\JsonSchema\JsonSchemaTypeFactory;
use Crustum\JsonSchema\Types\ObjectType;
use Crustum\JsonSchema\Types\StringType;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery;
use Mockery;
use Mockery\MockInterface;
use MongoDB\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use stdClass;

/**
 * Tests the MongoDB query MCP tool.
 */
#[CoversClass(MongoDatabaseQuery::class)]
class MongoDatabaseQueryTest extends TestCase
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

        parent::tearDown();
    }

    /**
     * Allowed read commands pass through and return rows.
     *
     * @return void
     */
    public function testAllowedReadCommandsPass(): void
    {
        $commands = [
            ['find' => 'users', 'filter' => ['active' => true]],
            ['aggregate' => 'users', 'pipeline' => [['$match' => ['active' => true]]]],
            ['count' => 'users'],
            ['distinct' => 'users', 'key' => 'email'],
        ];

        foreach ($commands as $index => $command) {
            $name = 'mongo_query_allow_' . $index;
            $this->registerConnection($name, $this->mockConnection());

            $rows = [['ok' => 1, 'command' => $index]];
            $data = $this->toolJson(
                $this->mockTool($rows)->handle(new Request([
                    'database' => $name,
                    'command' => $command,
                ])),
            );

            $this->assertSame($rows, $data);
        }
    }

    /**
     * Write commands are blocked before touching the database.
     *
     * @return void
     */
    public function testWriteCommandsAreBlocked(): void
    {
        $commands = [
            ['insert' => 'users'],
            ['update' => 'users'],
            ['delete' => 'users'],
            ['drop' => 'users'],
            ['dropDatabase' => 1],
            ['create' => 'users'],
            ['createIndexes' => 'users'],
            ['dropIndexes' => 'users'],
            ['findAndModify' => 'users'],
        ];

        foreach ($commands as $index => $command) {
            $name = 'mongo_query_block_' . $index;
            $this->registerConnection($name, $this->mockConnection());

            $response = $this->mockTool()->handle(new Request([
                'database' => $name,
                'command' => $command,
            ]));

            $this->assertTrue($response->isError());
            $this->assertStringContainsString(
                'Only read commands are allowed (aggregate, count, distinct, find).',
                (string)$response->content(),
            );
        }
    }

    /**
     * Empty commands are rejected.
     *
     * @return void
     */
    public function testEmptyCommandIsRejected(): void
    {
        $this->registerConnection('mongo_query_empty', $this->mockConnection());

        $argumentSets = [
            ['database' => 'mongo_query_empty'],
            ['database' => 'mongo_query_empty', 'command' => []],
        ];

        foreach ($argumentSets as $arguments) {
            $response = $this->mockTool()->handle(new Request($arguments));

            $this->assertTrue($response->isError());
            $this->assertStringContainsString(
                'Please pass a valid Mongo command',
                (string)$response->content(),
            );
        }
    }

    /**
     * Write stages are blocked at the top level and inside sub-pipelines.
     *
     * @return void
     */
    public function testWriteStagesAreBlocked(): void
    {
        $pipelines = [
            'top-level $merge' => [['$merge' => 'other']],
            'top-level $out' => [['$out' => 'other']],
            '$merge in $facet' => [['$facet' => ['a' => [['$merge' => 'other']]]]],
            '$out in $lookup' => [
                ['$lookup' => ['from' => 'other', 'pipeline' => [['$out' => 'backup']]]],
            ],
            '$merge in $unionWith' => [
                ['$unionWith' => ['coll' => 'other', 'pipeline' => [['$merge' => 'backup']]]],
            ],
        ];

        foreach (array_values($pipelines) as $index => $pipeline) {
            $name = 'mongo_query_stage_' . $index;
            $this->registerConnection($name, $this->mockConnection());

            $response = $this->mockTool()->handle(new Request([
                'database' => $name,
                'command' => ['aggregate' => 'users', 'pipeline' => $pipeline],
            ]));

            $this->assertTrue($response->isError());
            $this->assertStringContainsString(
                'Only read aggregation stages are allowed.',
                (string)$response->content(),
            );
        }
    }

    /**
     * Read stages and nested read sub-pipelines pass.
     *
     * @return void
     */
    public function testReadStagesAndNestedReadsPass(): void
    {
        $this->registerConnection('mongo_query_reads', $this->mockConnection());

        $rows = [['_id' => 1]];
        $data = $this->toolJson(
            $this->mockTool($rows)->handle(new Request([
                'database' => 'mongo_query_reads',
                'command' => [
                    'aggregate' => 'users',
                    'pipeline' => [
                        ['$match' => ['active' => true]],
                        ['$lookup' => [
                            'from' => 'orders',
                            'pipeline' => [['$match' => ['paid' => true]]],
                        ]],
                        ['$facet' => ['a' => [['$group' => ['_id' => null]]]]],
                        ['$unionWith' => 'archived'],
                        ['$sort' => ['name' => 1]],
                    ],
                ],
            ])),
        );

        $this->assertSame($rows, $data);
    }

    /**
     * Deep sub-pipeline nesting is rejected.
     *
     * @return void
     */
    public function testNestingCapIsEnforced(): void
    {
        $this->registerConnection('mongo_query_nesting', $this->mockConnection());

        $pipeline = [['$match' => []]];

        for ($i = 0; $i < 101; $i++) {
            $pipeline = [['$facet' => ['nested' => $pipeline]]];
        }

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_nesting',
            'command' => ['aggregate' => 'users', 'pipeline' => $pipeline],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'Aggregation nesting exceeds the maximum of 100 levels.',
            (string)$response->content(),
        );
    }

    /**
     * Oversized pipelines are rejected.
     *
     * @return void
     */
    public function testStageCapIsEnforced(): void
    {
        $this->registerConnection('mongo_query_stages', $this->mockConnection());

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_stages',
            'command' => [
                'aggregate' => 'users',
                'pipeline' => array_fill(0, 1001, ['$match' => ['active' => true]]),
            ],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'A pipeline exceeds the maximum of 1000 stages.',
            (string)$response->content(),
        );
    }

    /**
     * Non-Mongo connections are rejected.
     *
     * @return void
     */
    public function testNonMongoConnectionReturnsError(): void
    {
        $this->registerConnection('mongo_query_sql', Mockery::mock(CakeConnection::class));

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_sql',
            'command' => ['find' => 'users'],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'does not support MQL execution',
            (string)$response->content(),
        );
    }

    /**
     * Driver failures are wrapped without leaking the guard wording.
     *
     * @return void
     */
    public function testDriverFailureIsWrapped(): void
    {
        $this->registerConnection('mongo_query_fail', $this->mockConnection());

        $tool = Mockery::mock(MongoDatabaseQuery::class)->makePartial();
        $tool->shouldAllowMockingProtectedMethods();
        $tool->shouldReceive('executeCommand')->andThrow(new RuntimeException('boom'));

        $response = $tool->handle(new Request([
            'database' => 'mongo_query_fail',
            'command' => ['find' => 'users'],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString('Query failed: boom', (string)$response->content());
    }

    /**
     * Read commands stay allowed even when collection names look like write verbs.
     *
     * Only the first command key is validated, never the collection name.
     *
     * @return void
     */
    public function testWriteNamedCollectionsPass(): void
    {
        $commands = [
            ['find' => 'insert'],
            ['count' => 'update'],
            ['distinct' => 'drop', 'key' => 'email'],
            ['aggregate' => 'delete', 'pipeline' => []],
        ];

        foreach ($commands as $index => $command) {
            $name = 'mongo_query_named_' . $index;
            $this->registerConnection($name, $this->mockConnection());

            $rows = [['ok' => 1]];
            $data = $this->toolJson(
                $this->mockTool($rows)->handle(new Request([
                    'database' => $name,
                    'command' => $command,
                ])),
            );

            $this->assertSame($rows, $data);
        }
    }

    /**
     * Unknown stages are rejected so future write stages fail closed.
     *
     * @return void
     */
    public function testUnknownStageIsBlocked(): void
    {
        $this->registerConnection('mongo_query_unknown', $this->mockConnection());

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_unknown',
            'command' => ['aggregate' => 'users', 'pipeline' => [['$someFutureWriteStage' => []]]],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'Only read aggregation stages are allowed. Found: someFutureWriteStage',
            (string)$response->content(),
        );
    }

    /**
     * Malformed pipelines are rejected as invalid commands.
     *
     * @return void
     */
    public function testMalformedPipelineIsRejected(): void
    {
        $this->registerConnection('mongo_query_malformed', $this->mockConnection());

        $commands = [
            ['aggregate' => 'users', 'pipeline' => 'not-an-array'],
            ['aggregate' => 'users', 'pipeline' => ['not-a-stage']],
            ['aggregate' => 'users', 'pipeline' => [['$facet' => 'not-an-array']]],
        ];

        foreach ($commands as $command) {
            $response = $this->mockTool()->handle(new Request([
                'database' => 'mongo_query_malformed',
                'command' => $command,
            ]));

            $this->assertTrue($response->isError());
            $this->assertStringContainsString(
                'Please pass a valid Mongo command',
                (string)$response->content(),
            );
        }
    }

    /**
     * Stage bodies are never inspected, so write-like field names pass.
     *
     * @return void
     */
    public function testWriteLikeFieldNamesPass(): void
    {
        $this->registerConnection('mongo_query_fields', $this->mockConnection());

        $rows = [['_id' => 1]];
        $data = $this->toolJson(
            $this->mockTool($rows)->handle(new Request([
                'database' => 'mongo_query_fields',
                'command' => [
                    'aggregate' => 'users',
                    'pipeline' => [
                        ['$match' => ['merge' => ['$exists' => true]]],
                        ['$project' => ['merge' => 1, 'out' => 1]],
                    ],
                ],
            ])),
        );

        $this->assertSame($rows, $data);
    }

    /**
     * Empty documents are normalized so the driver encodes BSON objects.
     *
     * `{}` becomes an empty PHP array after the MCP JSON round-trip.
     * Normalization covers only positions where the server grammar demands a
     * document (`filter`, `cursor`, `$match` bodies); valid empty arrays
     * (`pipeline`, `$in` operands) are left untouched.
     *
     * @return void
     */
    public function testEmptyDocumentsAreNormalized(): void
    {
        $this->registerConnection('mongo_query_cursor', $this->mockConnection());

        $tool = Mockery::mock(MongoDatabaseQuery::class)->makePartial();
        $tool->shouldAllowMockingProtectedMethods();
        $tool->shouldReceive('executeCommand')
            ->with(Mockery::type(Database::class), [
                'find' => 'users',
                'filter' => new stdClass(),
                'projection' => new stdClass(),
            ])
            ->andReturn([['_id' => 1]]);

        $data = $this->toolJson($tool->handle(new Request([
            'database' => 'mongo_query_cursor',
            'command' => ['find' => 'users', 'filter' => [], 'projection' => []],
        ])));

        $this->assertSame([['_id' => 1]], $data);
    }

    /**
     * Stage bodies and cursor normalize recursively; array positions survive.
     *
     * @return void
     */
    public function testStageDocumentsAreNormalizedRecursively(): void
    {
        $this->registerConnection('mongo_query_normalize', $this->mockConnection());

        $tool = Mockery::mock(MongoDatabaseQuery::class)->makePartial();
        $tool->shouldAllowMockingProtectedMethods();
        $tool->shouldReceive('executeCommand')
            ->with(Mockery::type(Database::class), [
                'aggregate' => 'users',
                'pipeline' => [
                    ['$match' => new stdClass()],
                    ['$match' => ['status' => ['$in' => []]]],
                    ['$facet' => ['a' => [['$match' => new stdClass()]]]],
                ],
                'cursor' => new stdClass(),
            ])
            ->andReturn([['_id' => 1]]);

        $data = $this->toolJson($tool->handle(new Request([
            'database' => 'mongo_query_normalize',
            'command' => [
                'aggregate' => 'users',
                'pipeline' => [
                    ['$match' => []],
                    ['$match' => ['status' => ['$in' => []]]],
                    ['$facet' => ['a' => [['$match' => []]]]],
                ],
                'cursor' => [],
            ],
        ])));

        $this->assertSame([['_id' => 1]], $data);
    }

    /**
     * Missing connections surface as query failures.
     *
     * @return void
     */
    public function testMissingConnectionReturnsError(): void
    {
        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_ghost',
            'command' => ['find' => 'users'],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString('Query failed:', (string)$response->content());
    }

    /**
     * The connection defaults to `mongo` like the rest of the plugin.
     *
     * @return void
     */
    public function testDefaultsToMongoConnection(): void
    {
        $this->swapMongoConnection($this->mockConnection());

        $rows = [['ok' => 1]];
        $data = $this->toolJson(
            $this->mockTool($rows)->handle(new Request([
                'command' => ['find' => 'users'],
            ])),
        );

        $this->assertSame($rows, $data);
    }

    /**
     * The derived tool name never collides with the Ignis built-in tools.
     *
     * @return void
     */
    public function testToolNameDoesNotCollideWithIgnisBuiltins(): void
    {
        $this->assertSame('mongo-database-query', new MongoDatabaseQuery()->name());
    }

    /**
     * The input schema describes the command and database arguments.
     *
     * @return void
     */
    public function testSchemaDescribesInputs(): void
    {
        $schema = new MongoDatabaseQuery()->schema(new JsonSchemaTypeFactory());

        $this->assertSame(['command', 'database'], array_keys($schema));
        $this->assertInstanceOf(ObjectType::class, $schema['command']);
        $this->assertInstanceOf(StringType::class, $schema['database']);
    }

    /**
     * Non-array stages pass normalization untouched.
     *
     * @return void
     */
    public function testNonArrayStagesPassNormalization(): void
    {
        $this->registerConnection('mongo_query_nonarray', $this->mockConnection());

        $rows = [['_id' => 1]];
        $data = $this->toolJson(
            $this->mockTool($rows)->handle(new Request([
                'database' => 'mongo_query_nonarray',
                'command' => ['find' => 'users', 'pipeline' => ['not-a-stage']],
            ])),
        );

        $this->assertSame($rows, $data);
    }

    /**
     * Non-string operators pass normalization untouched.
     *
     * @return void
     */
    public function testNonStringOperatorsPassNormalization(): void
    {
        $this->registerConnection('mongo_query_nonstring', $this->mockConnection());

        $rows = [['_id' => 1]];
        $data = $this->toolJson(
            $this->mockTool($rows)->handle(new Request([
                'database' => 'mongo_query_nonstring',
                'command' => ['find' => 'users', 'pipeline' => [[5 => 'x']]],
            ])),
        );

        $this->assertSame($rows, $data);
    }

    /**
     * Non-string operators are rejected in aggregations.
     *
     * @return void
     */
    public function testNonStringOperatorIsRejected(): void
    {
        $this->registerConnection('mongo_query_badop', $this->mockConnection());

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_badop',
            'command' => ['aggregate' => 'users', 'pipeline' => [[5 => 'x']]],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'Please pass a valid Mongo command',
            (string)$response->content(),
        );
    }

    /**
     * Facet branches must be arrays.
     *
     * @return void
     */
    public function testFacetBranchMustBeArray(): void
    {
        $this->registerConnection('mongo_query_facetstr', $this->mockConnection());

        $response = $this->mockTool()->handle(new Request([
            'database' => 'mongo_query_facetstr',
            'command' => ['aggregate' => 'users', 'pipeline' => [['$facet' => ['a' => 'x']]]],
        ]));

        $this->assertTrue($response->isError());
        $this->assertStringContainsString(
            'Please pass a valid Mongo command',
            (string)$response->content(),
        );
    }

    /**
     * Lookup and unionWith sub-pipelines must be arrays.
     *
     * @return void
     */
    public function testLookupPipelineMustBeArray(): void
    {
        $this->registerConnection('mongo_query_lookupstr', $this->mockConnection());

        foreach (['$lookup', '$unionWith'] as $operator) {
            $response = $this->mockTool()->handle(new Request([
                'database' => 'mongo_query_lookupstr',
                'command' => [
                    'aggregate' => 'users',
                    'pipeline' => [[$operator => ['from' => 't', 'pipeline' => 'x']]],
                ],
            ]));

            $this->assertTrue($response->isError());
            $this->assertStringContainsString(
                'Please pass a valid Mongo command',
                (string)$response->content(),
            );
        }
    }

    /**
     * Build a mocked Mongo connection.
     *
     * @return \Crustum\Mongo\Database\Connection&MockInterface Mocked connection
     */
    private function mockConnection(): Connection&MockInterface
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getDatabase')->andReturn(Mockery::mock(Database::class));

        return $connection;
    }

    /**
     * Build a tool with stubbed command execution.
     *
     * @param array<int, mixed> $rows Rows to return from execution
     * @return \Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery&MockInterface Tool with stubbed execution
     */
    private function mockTool(array $rows = [['ok' => 1]]): MongoDatabaseQuery&MockInterface
    {
        $tool = Mockery::mock(MongoDatabaseQuery::class)->makePartial();
        $tool->shouldAllowMockingProtectedMethods();
        $tool->shouldReceive('executeCommand')->andReturn($rows);

        return $tool;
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
     * @return array<int, mixed> Decoded payload
     */
    private function toolJson(Response $response): array
    {
        $this->assertFalse($response->isError(), 'Tool response: ' . $response->content());

        $decoded = json_decode((string)$response->content(), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
