<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Ignis\Mcp\Tools;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

/**
 * Live round trip for the Mongo MCP tools against the testsuite connection.
 *
 * The guard matrix lives in the mock-only suites; this file proves the real
 * wiring once per tool (BSON shapes, validator-derived fields, command
 * execution) on a dedicated collection that is dropped afterwards.
 */
#[CoversClass(MongoDatabaseSchema::class)]
#[CoversClass(MongoDatabaseQuery::class)]
class MongoToolsLiveTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Tool::class)) {
            self::markTestSkipped('crustum/mcp not installed');
        }
    }

    /**
     * Dedicated probe collection.
     *
     * @var string
     */
    private const string COLLECTION = 'mcp_tools_probe';

    /**
     * Drop the probe collection.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        try {
            $this->connection()->getDatabase()->dropCollection(self::COLLECTION);
        } catch (Throwable) {
        }

        parent::tearDown();
    }

    /**
     * Schema tool reads a live collection: validator fields, indexes, count.
     *
     * @return void
     */
    public function testSchemaRoundTrip(): void
    {
        $database = $this->connection()->getDatabase();
        $database->createCollection(self::COLLECTION, [
            'validator' => [
                '$jsonSchema' => [
                    'bsonType' => 'object',
                    'properties' => ['email' => ['bsonType' => 'string']],
                ],
            ],
        ]);
        $collection = $database->selectCollection(self::COLLECTION);
        $collection->createIndex(['email' => 1], ['unique' => true]);
        $collection->insertMany([
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com'],
        ]);

        $data = $this->toolJson((new MongoDatabaseSchema())->handle(new Request([
            'database' => 'test_mongo',
            'filter' => self::COLLECTION,
        ])));

        $details = $data['collections'][self::COLLECTION];

        $this->assertSame('collection', $details['type']);
        $this->assertSame(2, $details['estimated_document_count']);
        $this->assertSame(
            ['email' => 'string', '_id' => 'objectid'],
            $details['fields'],
        );
        $this->assertSame(['email' => 1], $details['indexes']['email_1']['keys']);
        $this->assertTrue($details['indexes']['email_1']['unique']);
    }

    /**
     * Query tool runs find and aggregate against live data.
     *
     * @return void
     */
    public function testQueryRoundTrip(): void
    {
        $database = $this->connection()->getDatabase();
        $database->createCollection(self::COLLECTION);
        $database->selectCollection(self::COLLECTION)->insertMany([
            ['email' => 'a@example.com'],
            ['email' => 'b@example.com'],
        ]);

        $tool = new MongoDatabaseQuery();

        $found = $this->toolJson($tool->handle(new Request([
            'database' => 'test_mongo',
            'command' => ['find' => self::COLLECTION],
        ])));

        $this->assertCount(2, $found);

        $grouped = $this->toolJson($tool->handle(new Request([
            'database' => 'test_mongo',
            'command' => [
                'aggregate' => self::COLLECTION,
                'pipeline' => [
                    ['$group' => ['_id' => null, 'count' => ['$sum' => 1]]],
                ],
                'cursor' => [],
            ],
        ])));

        $this->assertSame(2, $grouped[0]['count']);
    }

    /**
     * The testsuite Mongo connection.
     *
     * @return \Crustum\Mongo\Database\Connection
     */
    private function connection(): Connection
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Decode a successful tool response.
     *
     * @param \Crustum\Mcp\Response $response Tool response
     * @return array<int|string, mixed> Decoded payload
     */
    private function toolJson(Response $response): array
    {
        $this->assertFalse($response->isError(), 'Tool response: ' . $response->content());

        $decoded = json_decode((string)$response->content(), true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
