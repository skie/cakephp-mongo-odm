<?php
declare(strict_types=1);

namespace Crustum\Mongo\Panel;

use Cake\Datasource\ConnectionManager;
use Cake\Event\EventListenerInterface;
use Cake\Log\Log;
use Crustum\DebugBar\Service\RedactionService;
use DateTimeImmutable;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\MaxKey;
use MongoDB\BSON\MinKey;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\Regex;
use MongoDB\BSON\Timestamp;
use MongoDB\BSON\UTCDateTime;
use stdClass;
use Throwable;

/**
 * MongoDB debug panel.
 *
 * Duck-typed third-party panel for the DebugBar toolbar (loaded through its
 * legacy adapter, no dependency on toolbar classes): captures MongoDB
 * command documents through a Cake Log engine on the same scopes the Mongo
 * query logger writes, so neither the Mongo core nor DebugBar change.
 * Requires query logging on the connection (`'log' => true`).
 *
 * Each row is one command (operation plus collection) with a Payload tab
 * (exported command document as pretty JSON) and an Explain tab. Explain
 * runs on demand through the panel endpoint when the tab opens, using a small
 * vanilla script with zero shell changes, instead of slowing down every
 * captured command. The Queries panel never sees these rows: separate
 * hooks, separate endpoint.
 */
class MongoPanel implements EventListenerInterface
{
    /**
     * Plugin alias locating the panel element.
     *
     * @var string
     */
    public string $plugin = 'Crustum/Mongo';

    /**
     * Log engine key owned by this panel.
     *
     * @var string
     */
    protected const ENGINE = 'debugbar_mongo_capture';

    /**
     * Operations eligible for a live explain.
     *
     * Mirrors what the server accepts: all CRUD query operations.
     * Pure writes (`insert`) and catalog commands (`listCollections`,
     * `createIndexes`, …) have no query planner and stay gated.
     *
     * @var list<string>
     */
    protected const READ_OPERATIONS = ['find', 'aggregate', 'count', 'distinct', 'update', 'delete', 'findAndModify'];

    /**
     * Captured commands for the current request.
     *
     * @var array<int, array<string, mixed>>
     */
    protected static array $inbox = [];

    /**
     * Records one command under its correlation key.
     *
     * Explain runs on demand through the panel endpoint, not here: capture
     * stays a single pass with no extra round-trips per command.
     *
     * @param array<string, mixed> $context Log context with the command.
     * @return void
     */
    public static function capture(array $context): void
    {
        $command = static::normalizeCommand($context['command'] ?? null);
        if ($command === []) {
            return;
        }

        $operation = static::operation($command);
        $connection = (string)($context['connection'] ?? 'default');
        $database = (string)($context['database'] ?? '');
        $collection = (string)($context['collection'] ?? '');
        $duration = (float)($context['took'] ?? $context['duration_ms'] ?? 0);

        $payload = static::deepExport($command);

        static::$inbox[] = [
            'operation' => $operation,
            'database' => $database,
            'collection' => $collection,
            'connection' => $connection,
            'command' => $command,
            'duration_ms' => $duration,
            'duration_label' => static::formatDuration($duration),
            'payload' => $payload,
            'payload_json' => static::json($payload),
            'status' => 'sent',
            'status_label' => 'Sent',
            'started' => microtime(true),
        ];
    }

    /**
     * Reads captured commands without draining.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recorded(): array
    {
        return static::$inbox;
    }

    /**
     * Resets captured commands (long-lived workers).
     *
     * @return void
     */
    public static function clear(): void
    {
        static::$inbox = [];
    }

    /**
     * Panel title shown in the inspector navigation.
     *
     * @return string
     */
    public function title(): string
    {
        return 'Mongo';
    }

    /**
     * Element rendering the panel, resolved inside this plugin.
     *
     * @return string
     */
    public function elementName(): string
    {
        return 'Crustum/Mongo.mongo_panel';
    }

    /**
     * Lists captured commands for the inspector.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $groups = [];
        foreach (array_values(static::$inbox) as $index => $attempt) {
            $groups[] = static::shape($attempt, $index);
        }

        static::$inbox = [];

        $facets = ['connection' => [], 'operation' => []];
        foreach ($groups as $group) {
            foreach ((array)($group['filter_facets'] ?? []) as $token => $label) {
                if (str_starts_with((string)$token, 'connection:')) {
                    $facets['connection'][(string)$token] = $label;
                } elseif (str_starts_with((string)$token, 'operation:')) {
                    $facets['operation'][(string)$token] = $label;
                }
            }
        }

        return [
            'groups' => $groups,
            'summary' => ['count' => count($groups), 'attention' => 0],
            'facets' => $facets,
        ];
    }

    /**
     * Toolbar badge for the panel.
     *
     * @return string
     */
    public function summary(): string
    {
        $count = count(static::$inbox);

        return $count === 0 ? '' : "{$count} ops";
    }

    /**
     * Builds command rows for the DebugBar waterfall.
     *
     * Duck-typed timeline source: the toolbar picks it up with no core
     * changes. One row per command at capture start.
     *
     * @param array<string, mixed> $data Mongo panel data.
     * @param float $requestStart Request start as microtime(true).
     * @return list<array{at: float, duration_ms: float, type: string, label: string, panel: string, source: array{file: string, line: int}|null, ref: mixed}>
     */
    public function timelineEvents(array $data, float $requestStart): array
    {
        $events = [];
        foreach (array_values((array)($data['groups'] ?? [])) as $group) {
            $group = (array)$group;
            $started = (float)($group['started'] ?? 0);
            if ($started <= 0) {
                continue;
            }

            $events[] = [
                'at' => max(0.0, ($started - $requestStart) * 1000),
                'duration_ms' => max(0.0, (float)($group['duration_ms'] ?? 0)),
                'type' => 'mongo',
                'label' => mb_strimwidth((string)($group['label'] ?? 'command'), 0, 120, '…'),
                'panel' => 'mongo',
                'source' => null,
                'ref' => $group['group_id'] ?? null,
            ];
        }

        return $events;
    }

    /**
     * Registers the capture log engine.
     *
     * @return void
     */
    public function initialize(): void
    {
        if (Log::getConfig(static::ENGINE)) {
            Log::drop(static::ENGINE);
        }

        Log::setConfig(static::ENGINE, [
            'className' => MongoCaptureLog::class,
            'scopes' => MongoCaptureLog::SCOPES,
        ]);
    }

    /**
     * This panel captures through Cake Log, not events.
     *
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return [];
    }

    /**
     * Normalizes a logged command to plain arrays.
     *
     * The logged value may be a BSON document, a stdClass graph, or an
     * array with binary strings, none of which survive the tree export
     * or `json_encode()` directly. A JSON round-trip flattens all of them
     * (BSON types implement `JsonSerializable`) and substitutes invalid
     * UTF-8 instead of failing the whole document.
     *
     * @param mixed $command Raw logged command.
     * @return array<string, mixed>
     */
    protected static function normalizeCommand(mixed $command): array
    {
        $decoded = json_decode(
            (string)json_encode($command, JSON_INVALID_UTF8_SUBSTITUTE),
            true,
        );

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Exports a command document with no depth limit.
     *
     * The command is already JSON-normalized (full depth, circular-safe),
     * so only sensitive-leaf masking remains: a plain recursive walk
     * with no truncation budget.
     *
     * @param array<string, mixed> $command Normalized command document.
     * @return array<int|string, mixed> Plain data.
     */
    protected static function deepExport(array $command): array
    {
        return (new RedactionService())->maskSensitive($command);
    }

    /**
     * Encodes plain data as pretty JSON for code blocks.
     *
     * @param mixed $value Plain exported data.
     * @return string
     */
    protected static function json(mixed $value): string
    {
        $encoded = json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return is_string($encoded) ? $encoded : '{}';
    }

    /**
     * Revives BSON scalars lost in the JSON round-trip.
     *
     * `json_encode()` on BSON types emits Extended JSON (`{"$oid": …}`,
     * `{"$binary": …, "$type": …}`, …); sent back verbatim the server
     * rejects those shapes as literal `$`-fields (e.g. "cannot nest $
     * under $in"). Exact-shape matches convert back to BSON; anything
     * else recurses untouched. Never throws into the caller.
     *
     * @param mixed $value Plain exported data.
     */
    protected static function reviveBson(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if ($value !== [] && !array_is_list($value)) {
            [$scalar, $matched] = static::reviveScalar($value);
            if ($matched) {
                return $scalar;
            }
        }

        foreach ($value as $key => $item) {
            $value[$key] = static::reviveBson($item);
        }

        return $value;
    }

    /**
     * Matches one document against known Extended-JSON scalar shapes.
     *
     * @param array<string, mixed> $document Single document.
     * @return array{0:mixed, 1:bool} Revived value and whether it matched.
     */
    protected static function reviveScalar(array $document): array
    {
        try {
            if (count($document) === 1 && isset($document['$oid']) && is_string($document['$oid'])) {
                return [new ObjectId($document['$oid']), true];
            }

            if (
                count($document) === 2 && isset($document['$binary'], $document['$type'])
                && is_string($document['$binary']) && is_string($document['$type'])
            ) {
                $data = base64_decode($document['$binary'], true);
                if ($data !== false) {
                    return [new Binary($data, (int)hexdec($document['$type'])), true];
                }
            }

            if (count($document) === 1 && array_key_exists('$date', $document)) {
                $millis = static::dateToMillis($document['$date']);
                if ($millis !== null) {
                    return [new UTCDateTime($millis), true];
                }
            }

            if (count($document) === 1 && isset($document['$numberLong']) && is_numeric($document['$numberLong'])) {
                return [(int)$document['$numberLong'], true];
            }

            if (count($document) === 1 && isset($document['$numberInt']) && is_numeric($document['$numberInt'])) {
                return [(int)$document['$numberInt'], true];
            }

            if (count($document) === 1 && isset($document['$numberDouble']) && is_numeric($document['$numberDouble'])) {
                return [(float)$document['$numberDouble'], true];
            }

            if (count($document) === 1 && isset($document['$numberDecimal']) && is_string($document['$numberDecimal'])) {
                return [new Decimal128($document['$numberDecimal']), true];
            }

            if (count($document) === 1 && array_key_exists('$maxKey', $document)) {
                return [new MaxKey(), true];
            }

            if (count($document) === 1 && array_key_exists('$minKey', $document)) {
                return [new MinKey(), true];
            }

            if (
                count($document) === 1 && isset($document['$timestamp']) && is_array($document['$timestamp'])
                && isset($document['$timestamp']['t'], $document['$timestamp']['i'])
            ) {
                return [
                    new Timestamp((int)$document['$timestamp']['t'], (int)$document['$timestamp']['i']),
                    true,
                ];
            }

            if (
                isset($document['$regex']) && is_string($document['$regex'])
                && (count($document) === 1 || (count($document) === 2 && isset($document['$options']) && is_string($document['$options'])))
            ) {
                return [new Regex($document['$regex'], (string)($document['$options'] ?? '')), true];
            }
        } catch (Throwable) {
            // Fall through to no-match below.
        }

        return [null, false];
    }

    /**
     * Normalizes Extended-JSON date shapes to milliseconds.
     *
     * @param mixed $value `$date` payload.
     * @return int|null Milliseconds since epoch, or null when unknown.
     */
    protected static function dateToMillis(mixed $value): ?int
    {
        if (is_int($value) || is_float($value)) {
            return (int)$value;
        }

        if (is_array($value) && isset($value['$numberLong']) && is_numeric($value['$numberLong'])) {
            return (int)$value['$numberLong'];
        }

        if (is_string($value)) {
            if (is_numeric($value)) {
                return (int)$value;
            }

            try {
                return (int)(new DateTimeImmutable($value))->format('Uv');
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Restores BSON document types lost in the JSON round-trip.
     *
     * Empty BSON documents decode as `[]`, but the server rejects them in
     * document slots (`cursor` must be missing or an object; `filter` must
     * be an object). Only known document keys are converted; sequential
     * lists like `pipeline` stay arrays even when empty.
     *
     * @param array<string, mixed> $document Command document.
     * @param string $operation Operation name.
     * @return array<string, mixed>
     */
    protected static function bsonize(array $document, string $operation): array
    {
        if (array_key_exists('cursor', $document) && $document['cursor'] === []) {
            if ($operation === 'aggregate') {
                $document['cursor'] = new stdClass();
            } else {
                unset($document['cursor']);
            }
        }

        foreach (['filter', 'query', 'q', 'sort', 'projection'] as $key) {
            if (array_key_exists($key, $document) && $document[$key] === []) {
                $document[$key] = new stdClass();
            }
        }

        foreach ($document as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            if ($value === []) {
                continue;
            }

            if (array_is_list($value)) {
                $fixed = [];
                foreach ($value as $item) {
                    $fixed[] = is_array($item) ? static::bsonize($item, $operation) : $item;
                }

                $document[$key] = $fixed;
            } elseif (is_string($key)) {
                $document[$key] = static::bsonize($value, $operation);
            }
        }

        return $document;
    }

    /**
     * Runs a live read-only EXPLAIN for one captured command.
     *
     * Shared by the panel endpoint; never throws into the caller.
     *
     * @param string $connection Connection name.
     * @param array<string, mixed> $command Command document.
     * @return array<string, mixed> Plan payload or an unavailable reason.
     */
    public static function explainNow(string $connection, array $command): array
    {
        $operation = static::operation($command);
        if (!in_array($operation, static::READ_OPERATIONS, true)) {
            return ['unavailable_reason' => 'EXPLAIN is available for find, aggregate, count, distinct, update, delete and findAndModify.'];
        }

        try {
            $connectionObject = ConnectionManager::get($connection, false);
            if (!method_exists($connectionObject, 'getDatabase')) {
                return ['unavailable_reason' => 'Connection unavailable for EXPLAIN.'];
            }

            $document = $command;
            unset(
                $document['$db'],
                $document['lsid'],
                $document['$clusterTime'],
                $document['$readPreference'],
                $document['session'],
            );

            $document = static::bsonize(static::reviveBson($document), $operation);

            $cursor = $connectionObject->getDatabase()->command(['explain' => $document]);
            $plan = json_decode((string)json_encode($cursor->toArray()), true);
        } catch (Throwable $throwable) {
            return ['error' => 'EXPLAIN could not run: ' . $throwable->getMessage()];
        }

        if (!is_array($plan) || $plan === []) {
            return ['unavailable_reason' => 'EXPLAIN returned no plan.'];
        }

        if (array_is_list($plan) && count($plan) === 1) {
            $plan = $plan[0];
        }

        if (!is_array($plan)) {
            return ['unavailable_reason' => 'EXPLAIN returned no plan.'];
        }

        return [
            'plan' => $plan,
            'pretty' => static::json($plan),
            'mode' => 'explain',
            'driver' => 'MongoDB',
        ];
    }

    /**
     * Derives the operation name from a command document.
     *
     * @param array<string, mixed> $command Command document.
     * @return string
     */
    protected static function operation(array $command): string
    {
        foreach (['find', 'insert', 'update', 'delete', 'aggregate', 'count', 'distinct', 'findAndModify'] as $key) {
            if (array_key_exists($key, $command)) {
                return $key;
            }
        }

        $first = (string)array_key_first($command);

        return $first !== '' ? $first : 'command';
    }

    /**
     * Shapes one command for the inspector.
     *
     * @param array<string, mixed> $attempt Captured attempt.
     * @param int $index Zero-based position.
     * @return array<string, mixed>
     */
    protected static function shape(array $attempt, int $index): array
    {
        $operation = (string)($attempt['operation'] ?? 'command');
        $collection = (string)($attempt['collection'] ?? '');
        $database = (string)($attempt['database'] ?? '');
        $connection = (string)($attempt['connection'] ?? 'default');
        $duration = (float)($attempt['duration_ms'] ?? 0);
        $label = $operation . ($collection !== '' ? ' ' . $collection : '');

        $filterTokens = ['sent'];
        $filterFacets = [];
        $connectionToken = 'connection:' . static::slug($connection);
        if ($connectionToken !== 'connection:') {
            $filterTokens[] = $connectionToken;
            $filterFacets[$connectionToken] = $connection;
        }

        $operationToken = 'operation:' . static::slug($operation);
        if ($operationToken !== 'operation:') {
            $filterTokens[] = $operationToken;
            $filterFacets[$operationToken] = $operation;
        }

        return [
            'group_id' => 'mongo-' . ($index + 1),
            'execution' => $index + 1,
            'operation' => $operation,
            'label' => $label,
            'collection' => $collection,
            'database' => $database,
            'connection' => $connection,
            'command' => (array)($attempt['command'] ?? []),
            'status' => 'sent',
            'status_label' => 'Sent',
            'started' => (float)($attempt['started'] ?? 0),
            'duration_ms' => $duration,
            'duration_label' => static::formatDuration($duration),
            'payload' => (array)($attempt['payload'] ?? []),
            'payload_json' => (string)($attempt['payload_json'] ?? '{}'),
            'filter' => implode(' ', $filterTokens),
            'filter_facets' => $filterFacets,
            'search' => mb_strtolower(implode(' ', array_filter([
                $operation,
                $collection,
                $database,
                $connection,
                'Sent',
            ]))),
        ];
    }

    /**
     * URL-safe facet token fragment.
     *
     * @param string $value Raw value.
     * @return string
     */
    protected static function slug(string $value): string
    {
        $slug = strtolower(trim($value));

        return (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
    }

    /**
     * Formats milliseconds for list rows.
     *
     * @param float $milliseconds Duration.
     * @return string
     */
    protected static function formatDuration(float $milliseconds): string
    {
        if ($milliseconds >= 1000) {
            return number_format($milliseconds / 1000, 2) . ' s';
        }

        if ($milliseconds >= 1) {
            return number_format($milliseconds, $milliseconds >= 100 ? 0 : 1) . ' ms';
        }

        return number_format($milliseconds * 1000, 0) . ' µs';
    }
}
