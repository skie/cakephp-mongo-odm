<?php
declare(strict_types=1);

namespace Crustum\Mongo\Ignis\Mcp\Tools;

use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use MongoDB\Database;
use MongoDB\Model\CollectionInfo;
use Override;
use Throwable;

/**
 * MongoDB equivalent of the Ignis `database-schema` tool.
 *
 * Reads collection metadata from a CakePHP MongoDB connection. MongoDB has no
 * tables or columns, so this returns collection names, types, estimated
 * document counts, options, fields, and indexes instead of the SQL table
 * shape. Field types come from the ODM Schema layer (validator-derived, the
 * same types the ODM builds on). Use `summary` mode first, then request full
 * details for specific collections with `filter`.
 *
 * The derived tool name (`mongo-database-schema`) never collides with the
 * Ignis built-in `database-schema` tool. Register this class via
 * `Ignis.mcp.tools.include` so Ignis core stays SQL-only — the same slot a
 * future Panifex tool set would use for its own connection types.
 */
#[IsReadOnly]
class MongoDatabaseSchema extends Tool
{
    /**
     * Tool description.
     *
     * @var string
     */
    protected string $description = 'Read information about a MongoDB database. MongoDB does not use tables and columns, so this returns a summary of the collections. Use "summary" mode first to get an overview (collection names, types, and estimated document counts), then call again with "summary" set to false and a "filter" to get full details for specific collections (options and indexes). Only use this tool with a connection you already know uses MongoDB.';

    /**
     * Define the tool input schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema JSON schema builder
     * @return array<string, mixed>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'summary' => $schema->boolean()
                ->description('Return only collection names, types, and estimated document counts. Defaults to false.'),
            'database' => $schema->string()
                ->description('CakePHP datasource connection name. Must resolve to a MongoDB connection. Defaults to default.'),
            'filter' => $schema->string()
                ->description('Filter collections by name (substring match).'),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Database info
     */
    public function handle(Request $request): Response
    {
        $connectionName = (string)$request->get('database', 'default');

        if ($connectionName === '') {
            $connectionName = 'default';
        }

        $filter = (string)$request->get('filter', '');
        $summary = (bool)$request->get('summary', false);

        try {
            $connection = ConnectionManager::get($connectionName);

            if (!$connection instanceof Connection) {
                return Response::error('The configured connection does not support MongoDB inspection.');
            }

            return Response::json($this->rememberDatabaseInfo($connection, $connectionName, $filter, $summary));
        } catch (Throwable $throwable) {
            return Response::error('Failed to read database schema: ' . $throwable->getMessage());
        }
    }

    /**
     * Read database info with a short-lived cache and an uncached fallback.
     *
     * @param \Crustum\Mongo\Database\Connection $connection MongoDB connection
     * @param string $connectionName Datasource connection name
     * @param string $filter Collection name filter
     * @param bool $summary Whether to return summaries only
     * @return array{database: string, engine: string, collections: array<string, mixed>}
     */
    protected function rememberDatabaseInfo(
        Connection $connection,
        string $connectionName,
        string $filter,
        bool $summary,
    ): array {
        $cacheKey = sprintf('mongo_mcp_database_info:%s:%s:%d', $connectionName, $filter, (int)$summary);

        try {
            $pool = Cache::pool('default');
            $cached = $pool->get($cacheKey);

            if (
                is_array($cached)
                && ($cached['engine'] ?? null) === 'mongodb'
                && isset($cached['database'], $cached['collections'])
                && is_string($cached['database'])
                && is_array($cached['collections'])
            ) {
                return [
                    'engine' => 'mongodb',
                    'database' => $cached['database'],
                    'collections' => $cached['collections'],
                ];
            }

            $info = $this->getDatabaseInfo($connection, $filter, $summary);
            $pool->set($cacheKey, $info, 20);

            return $info;
        } catch (Throwable) {
            return $this->getDatabaseInfo($connection, $filter, $summary);
        }
    }

    /**
     * Build the database info payload.
     *
     * @param \Crustum\Mongo\Database\Connection $connection MongoDB connection
     * @param string $filter Collection name filter
     * @param bool $summary Whether to return summaries only
     * @return array{database: string, engine: string, collections: array<string, mixed>}
     */
    protected function getDatabaseInfo(Connection $connection, string $filter, bool $summary): array
    {
        $database = $connection->getDatabase();
        $collections = [];

        foreach ($database->listCollections() as $collectionInfo) {
            $name = $collectionInfo->getName();

            if ($filter !== '' && !str_contains(strtolower($name), strtolower($filter))) {
                continue;
            }

            $collections[$name] = $summary
                ? $this->getCollectionSummary($database, $collectionInfo)
                : $this->getCollectionDetails($connection, $collectionInfo);
        }

        return [
            'engine' => 'mongodb',
            'database' => $database->getDatabaseName(),
            'collections' => $collections,
        ];
    }

    /**
     * Build the summary row for one collection.
     *
     * @param \MongoDB\Database $database MongoDB database
     * @param \MongoDB\Model\CollectionInfo $collectionInfo Collection metadata
     * @return array{type: string, estimated_document_count: int}
     */
    protected function getCollectionSummary(Database $database, CollectionInfo $collectionInfo): array
    {
        return [
            'type' => $collectionInfo->getType(),
            'estimated_document_count' => $this->estimatedDocumentCount($database, $collectionInfo->getName()),
        ];
    }

    /**
     * Build the details row for one collection.
     *
     * Field types come from the ODM Schema layer (`describe()->typeMap()`),
     * which derives them from the collection `$jsonSchema` validators — the
     * same source the ODM itself builds types on. Collection type, document
     * count, and raw options have no Schema-layer equivalent and stay
     * driver-level reads.
     *
     * @param \Crustum\Mongo\Database\Connection $connection MongoDB connection
     * @param \MongoDB\Model\CollectionInfo $collectionInfo Collection metadata
     * @return array<string, mixed>
     */
    protected function getCollectionDetails(Connection $connection, CollectionInfo $collectionInfo): array
    {
        $name = $collectionInfo->getName();

        try {
            $schema = $connection->getSchemaCollection()->describe($name);

            return [
                'type' => $collectionInfo->getType(),
                'estimated_document_count' => $this->estimatedDocumentCount($connection->getDatabase(), $name),
                'options' => $collectionInfo->getOptions(),
                'fields' => $schema instanceof CollectionSchema ? $schema->typeMap() : [],
                'indexes' => $schema instanceof CollectionSchema ? $this->getIndexes($schema) : [],
            ];
        } catch (Throwable) {
            return ['error' => sprintf('Failed to get details for collection [%s].', $name)];
        }
    }

    /**
     * Estimate the document count for a collection, defaulting to zero.
     *
     * @param \MongoDB\Database $database MongoDB database
     * @param string $collection Collection name
     * @return int Estimated document count
     */
    protected function estimatedDocumentCount(Database $database, string $collection): int
    {
        try {
            return $database->getCollection($collection)->estimatedDocumentCount();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * List index metadata keyed by index name.
     *
     * @param \Crustum\Mongo\Database\Schema\CollectionSchema $schema Collection schema
     * @return array<string, array{keys: mixed, unique: bool}>
     */
    protected function getIndexes(CollectionSchema $schema): array
    {
        $indexes = [];

        foreach ($schema->indexes() as $name => $index) {
            $indexes[$name] = [
                'keys' => $index->getKey(),
                'unique' => $index->getUnique(),
            ];
        }

        return $indexes;
    }
}
