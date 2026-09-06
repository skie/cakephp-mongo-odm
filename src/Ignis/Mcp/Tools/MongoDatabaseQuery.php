<?php
declare(strict_types=1);

namespace Crustum\Mongo\Ignis\Mcp\Tools;

use Cake\Datasource\ConnectionManager;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Crustum\Mongo\Database\Connection;
use InvalidArgumentException;
use MongoDB\Database;
use Override;
use stdClass;
use Throwable;

/**
 * Mongo equivalent of the Ignis `database-query` tool.
 *
 * Runs read-only MQL commands against a Mongo connection. The Ignis
 * `database-query` tool only understands SQL, so MQL needs this dispatching
 * counterpart: same `database` connection param and `#[IsReadOnly]` plumbing,
 * but a `command` object (MQL document) instead of a SQL string.
 *
 * The derived tool name (`mongo-database-query`) never collides with the
 * Ignis built-in `database-query` tool. Register this class via
 * `Ignis.mcp.tools.include` so Ignis core stays SQL-only.
 */
#[IsReadOnly]
class MongoDatabaseQuery extends Tool
{
    /**
     * BSON objects are capped at 100 nesting levels.
     *
     * @see https://www.mongodb.com/docs/manual/reference/limits/#mongodb-limit-Nested-Depth-for-BSON-Documents
     */
    private const int MAX_NESTING_LEVEL = 100;

    /**
     * Aggregation pipelines are capped at 1000 stages.
     *
     * @see https://www.mongodb.com/docs/manual/core/aggregation-pipeline-limits/#number-of-stages-restrictions
     */
    private const int MAX_STAGES_PER_PIPELINE = 1000;

    /**
     * Tool description.
     *
     * @var string
     */
    protected string $description = 'Execute a read-only MQL command against a Mongo connection. Pass a "command" argument (an MQL command document, e.g. {"find": "users", "filter": {"active": true}}) — never SQL. Only read commands are allowed (aggregate, count, distinct, find). Aggregate commands require a "cursor" document (pass {} for default behavior). Only use this tool with a connection you already know uses Mongo.';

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
            'command' => $schema->object()
                ->description('The MQL command to execute. Only read commands are allowed (i.e. aggregate, count, distinct, find). Aggregate requires a "cursor" object ({} is fine).')
                ->required(),
            'database' => $schema->string()
                ->description('CakePHP datasource connection name. Must resolve to a Mongo connection. Defaults to mongo.'),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Query result
     */
    public function handle(Request $request): Response
    {
        $connectionName = (string)$request->get('database', 'mongo');

        try {
            $connection = ConnectionManager::get($connectionName !== '' ? $connectionName : 'mongo');

            if (!$connection instanceof Connection) {
                return Response::error('The configured connection does not support MQL execution.');
            }

            return Response::json($this->handleMql($request->array('command'), $connection));
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        } catch (Throwable $exception) {
            return Response::error('Query failed: ' . $exception->getMessage());
        }
    }

    /**
     * Validate an MQL command document and run it.
     *
     * @param array<string, mixed> $command MQL command document
     * @param \Crustum\Mongo\Database\Connection $connection Mongo connection
     * @return array<int, mixed> Command result documents
     * @throws \InvalidArgumentException When the command is not a read-only command
     */
    private function handleMql(array $command, Connection $connection): array
    {
        if ($command === []) {
            throw new InvalidArgumentException('Please pass a valid Mongo command');
        }

        // Allowed CRUD commands (https://www.mongodb.com/docs/manual/reference/mql/crud-commands/)
        $allowList = ['aggregate', 'count', 'distinct', 'find'];
        $operation = array_key_first($command);

        if (!in_array($operation, $allowList, true)) {
            throw new InvalidArgumentException(sprintf('Only read commands are allowed (%s).', implode(', ', $allowList)));
        }

        if ($operation === 'aggregate') {
            $pipeline = $command['pipeline'] ?? [];

            if (!is_array($pipeline)) {
                throw new InvalidArgumentException('Please pass a valid Mongo command');
            }

            // Check nested write ops recursively with conservative allow list
            $this->ensureNoNestedWriteInAggregation($pipeline);
        }

        return $this->executeCommand($connection->getDatabase(), $this->normalizeCommand($command));
    }

    /**
     * Normalize ambiguous empty arrays into empty BSON documents.
     *
     * After the MCP JSON round-trip `{}` and `[]` are indistinguishable (both
     * decode to an empty PHP array), which the driver would encode as a BSON
     * array. Conversion happens only where the server grammar demands a
     * document — an array there is always a server error, so normalization
     * can only fix commands, never break working ones. Positions where empty
     * arrays are valid (`pipeline`, `$facet` branches, `$in`-style operator
     * operands) are left untouched.
     *
     * @param array<string, mixed> $command Validated MQL command
     * @return array<string, mixed> Command with documents normalized
     */
    private function normalizeCommand(array $command): array
    {
        foreach (['cursor', 'filter', 'query', 'projection', 'sort'] as $key) {
            if (($command[$key] ?? null) === []) {
                $command[$key] = new stdClass();
            }
        }

        if (isset($command['pipeline']) && is_array($command['pipeline'])) {
            $command['pipeline'] = array_map($this->normalizeStage(...), $command['pipeline']);
        }

        return $command;
    }

    /**
     * Normalize one aggregation stage, recursing into sub-pipelines.
     *
     * @param mixed $stage Single-key stage document
     * @return mixed Stage with documents normalized
     */
    private function normalizeStage(mixed $stage): mixed
    {
        if (!is_array($stage)) {
            return $stage;
        }

        $operator = array_key_first($stage);

        if (!is_string($operator)) {
            return $stage;
        }

        $stageName = str_replace('$', '', $operator);
        $stageBody = $stage[$operator];

        if ($stageName === 'facet' && is_array($stageBody)) {
            foreach ($stageBody as $branch => $subPipeline) {
                if (is_array($subPipeline)) {
                    $stageBody[$branch] = array_map($this->normalizeStage(...), $subPipeline);
                }
            }

            $stage[$operator] = $stageBody;

            return $stage;
        }

        if (
            ($stageName === 'lookup' || $stageName === 'unionWith')
            && is_array($stageBody)
            && isset($stageBody['pipeline'])
            && is_array($stageBody['pipeline'])
        ) {
            $stageBody['pipeline'] = array_map($this->normalizeStage(...), $stageBody['pipeline']);
            $stage[$operator] = $stageBody;

            return $stage;
        }

        if ($stageBody === []) {
            $stage[$operator] = new stdClass();
        }

        return $stage;
    }

    /**
     * Run the validated command against the Mongo database.
     *
     * Split out so tests can stub execution without a live server or a mock
     * of the final `MongoDB\Driver\Cursor` class.
     *
     * @param \MongoDB\Database $database Mongo database
     * @param array<string, mixed> $command Validated MQL command
     * @return array<int, mixed> Command result documents
     */
    protected function executeCommand(Database $database, array $command): array
    {
        return $database->command($command)->toArray();
    }

    /**
     * Reject write stages anywhere inside an aggregation pipeline.
     *
     * Every known read-only stage is allow-listed (rather than denying
     * `$merge`/`$out`) so write stages added in the future are rejected by
     * default. The list matches `ValidStageList::STAGES` minus the two write
     * stages `$merge` and `$out`, which the pipeline compiler accepts but this
     * read-only tool must refuse.
     *
     * @see https://www.mongodb.com/docs/manual/reference/mql/aggregation-stages
     * @param array<int|string, mixed> $pipeline Aggregation pipeline stages
     * @param int $level Current sub-pipeline nesting level
     * @return void
     * @throws \InvalidArgumentException When a write stage, cap overflow, or malformed stage is found
     */
    private function ensureNoNestedWriteInAggregation(array $pipeline, int $level = 1): void
    {
        if ($level > self::MAX_NESTING_LEVEL) {
            throw new InvalidArgumentException(sprintf('Aggregation nesting exceeds the maximum of %d levels.', self::MAX_NESTING_LEVEL));
        }

        if (count($pipeline) > self::MAX_STAGES_PER_PIPELINE) {
            throw new InvalidArgumentException(sprintf('A pipeline exceeds the maximum of %d stages.', self::MAX_STAGES_PER_PIPELINE));
        }

        // These aggregation stages may contain nested aggregation pipelines
        // and must be checked for write ops recursively.
        $supportsNestedWrites = ['facet', 'lookup', 'unionWith'];

        // Every known read-only aggregation stage. Kept as an allow list (rather than
        // denying $merge/$out) so that write stages added in the future are rejected by
        // default. See https://www.mongodb.com/docs/manual/reference/mql/aggregation-stages
        $allowList = array_merge($supportsNestedWrites, [
            'addFields',
            'bucket',
            'bucketAuto',
            'changeStream',
            'changeStreamSplitLargeEvent',
            'collStats',
            'count',
            'currentOp',
            'densify',
            'documents',
            'fill',
            'geoNear',
            'graphLookup',
            'group',
            'indexStats',
            'limit',
            'listLocalSessions',
            'listSampledQueries',
            'listSearchIndexes',
            'listSessions',
            'match',
            'planCacheStats',
            'project',
            'redact',
            'replaceRoot',
            'replaceWith',
            'sample',
            'search',
            'searchMeta',
            'set',
            'setWindowFields',
            'shardedDataDistribution',
            'skip',
            'sort',
            'sortByCount',
            'unwind',
            'unset',
            'vectorSearch',
        ]);

        // A pipeline is a list of single-key stage documents, e.g. [['$match' => [...]], ...].
        foreach ($pipeline as $stage) {
            if (!is_array($stage)) {
                throw new InvalidArgumentException('Please pass a valid Mongo command');
            }

            $operator = array_key_first($stage);

            if (!is_string($operator)) {
                throw new InvalidArgumentException('Please pass a valid Mongo command');
            }

            $stageName = str_replace('$', '', $operator);
            $stageBody = $stage[$operator];

            if (!in_array($stageName, $allowList, true)) {
                throw new InvalidArgumentException(sprintf('Only read aggregation stages are allowed. Found: %s', $stageName));
            }

            if (!in_array($stageName, $supportsNestedWrites, true)) {
                continue;
            }

            switch ($stageName) {
                case 'facet':
                    if (!is_array($stageBody)) {
                        throw new InvalidArgumentException('Please pass a valid Mongo command');
                    }

                    array_walk($stageBody, function (mixed $subPipeline) use ($level): void {
                        if (!is_array($subPipeline)) {
                            throw new InvalidArgumentException('Please pass a valid Mongo command');
                        }

                        $this->ensureNoNestedWriteInAggregation($subPipeline, $level + 1);
                    });

                    break;

                case 'lookup':
                case 'unionWith':
                    // Both stages take an optional single sub-pipeline; unionWith may also be a plain collection name.
                    if (is_array($stageBody) && isset($stageBody['pipeline'])) {
                        $nested = $stageBody['pipeline'];

                        if (!is_array($nested)) {
                            throw new InvalidArgumentException('Please pass a valid Mongo command');
                        }

                        $this->ensureNoNestedWriteInAggregation($nested, $level + 1);
                    }

                    break;
            }
        }
    }
}
