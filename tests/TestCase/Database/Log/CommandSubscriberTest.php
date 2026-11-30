<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Log;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Log\CommandSubscriber;
use Crustum\Mongo\Database\Log\MongoLogger;
use Exception;
use MongoDB\Driver\Monitoring\CommandFailedEvent;
use MongoDB\Driver\Monitoring\CommandStartedEvent;
use MongoDB\Driver\Monitoring\CommandSucceededEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LogLevel;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Tests for CommandSubscriber against a real Mongo connection.
 */
#[CoversClass(CommandSubscriber::class)]
class CommandSubscriberTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * @var \Crustum\Mongo\Test\TestCase\Database\Log\MemoryLogger
     */
    protected MemoryLogger $inner;

    /**
     * @var \Crustum\Mongo\Database\Log\MongoLogger
     */
    protected MongoLogger $mongoLogger;

    /**
     * @var \Crustum\Mongo\Database\Log\CommandSubscriber
     */
    protected CommandSubscriber $subscriber;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        CommandSubscriber::resetMonitor();
        $this->connection = ConnectionManager::get('test_mongo');
        $this->inner = new MemoryLogger();
        $this->mongoLogger = new MongoLogger($this->inner);
        $this->subscriber = CommandSubscriber::attach($this->mongoLogger);
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        CommandSubscriber::resetMonitor();
        parent::tearDown();
    }

    /**
     * Test a find command is logged with a numReturn of the matched rows.
     *
     * @return void
     */
    public function testFindCommandIsLogged(): void
    {
        $collection = $this->connection->getDatabase()->selectCollection('log_find_test');
        $collection->drop();
        $collection->insertMany([
            ['title' => 'one'],
            ['title' => 'two'],
        ]);

        $this->inner->records = [];
        $collection->find(['title' => 'one'])->toArray();

        $record = $this->assertLoggedCommand('find');
        $this->assertSame('log_find_test', $record['context']['collection']);
        $this->assertSame(1, $record['context']['numReturn']);
        $this->assertGreaterThanOrEqual(0, $record['context']['duration_ms']);
    }

    /**
     * Test an insert command is logged with n = 1.
     *
     * @return void
     */
    public function testInsertCommandIsLogged(): void
    {
        $collection = $this->connection->getDatabase()->selectCollection('log_insert_test');
        $collection->drop();

        $this->inner->records = [];
        $collection->insertOne(['title' => 'three']);

        $record = $this->assertLoggedCommand('insert');
        $this->assertSame('log_insert_test', $record['context']['collection']);
        $this->assertSame(1, $record['context']['numReturn']);
    }

    /**
     * Test commands are not logged while the subscriber is disabled.
     *
     * @return void
     */
    public function testDisabledSubscriberLogsNothing(): void
    {
        CommandSubscriber::detach($this->mongoLogger);
        $this->assertFalse($this->subscriber->isEnabled());

        $collection = $this->connection->getDatabase()->selectCollection('log_disabled_test');
        $collection->drop();
        $collection->insertOne(['title' => 'four']);

        $this->assertCount(0, $this->inner->records);
    }

    /**
     * Test repeated enable() does not register the subscriber twice.
     *
     * @return void
     */
    public function testEnableIsIdempotent(): void
    {
        $collection = $this->connection->getDatabase()->selectCollection('log_enable_once_test');
        $collection->drop();

        $this->subscriber->enable();
        $this->subscriber->enable();
        $this->assertTrue($this->subscriber->isEnabled());

        $this->inner->records = [];
        $collection->insertOne(['title' => 'once']);

        $inserts = [];
        foreach ($this->inner->records as $record) {
            $message = $record[2];
            if (is_array($message) && ($message['command']['insert'] ?? null) !== null) {
                $inserts[] = $record;
            }
        }

        $this->assertCount(1, $inserts);
    }

    /**
     * Test two drivers share one process-wide subscriber.
     *
     * @return void
     */
    public function testAttachSharesSingleMonitor(): void
    {
        $secondInner = new MemoryLogger();
        $secondLogger = new MongoLogger($secondInner);
        $second = CommandSubscriber::attach($secondLogger);

        $this->assertSame($this->subscriber, $second);
        $this->assertSame(2, $this->subscriber->loggerCount());

        CommandSubscriber::detach($secondLogger);
        $this->assertSame(1, $this->subscriber->loggerCount());
        $this->assertTrue($this->subscriber->isEnabled());
    }

    /**
     * Test each logger only records commands for its configured database.
     *
     * @return void
     */
    public function testLoggersFilterByDatabase(): void
    {
        CommandSubscriber::resetMonitor();

        $database = (string)$this->connection->config()['database'];
        $matchedInner = new MemoryLogger();
        $otherInner = new MemoryLogger();
        CommandSubscriber::attach(new MongoLogger($matchedInner, ['database' => $database]));
        CommandSubscriber::attach(new MongoLogger($otherInner, ['database' => $database . '_other']));

        $collection = $this->connection->getDatabase()->selectCollection('log_db_filter_test');
        $collection->drop();

        $matchedInner->records = [];
        $otherInner->records = [];
        $collection->insertOne(['title' => 'scoped']);

        $this->assertNotEmpty($matchedInner->records);
        $this->assertCount(0, $otherInner->records);
    }

    /**
     * Asserts a logged record for the given operation and returns it.
     *
     * @param string $operation The expected operation name.
     * @return array{level: string, message: string, context: array<string, mixed>}
     */
    protected function assertLoggedCommand(string $operation): array
    {
        $this->assertNotEmpty($this->inner->records);

        $matching = [];
        foreach ($this->inner->records as $record) {
            $message = $record[2];
            if (is_array($message) && ($message['command'][$operation] ?? null) !== null) {
                $matching[] = $record;
            }
        }

        $this->assertNotEmpty($matching, "No logged record for {$operation}");

        return [
            'level' => $matching[0][0],
            'message' => $matching[0][1],
            'context' => $matching[0][2],
        ];
    }

    /**
     * Test getLogger returns the attached logger.
     *
     * @return void
     */
    public function testGetLoggerReturnsAttachedLogger(): void
    {
        $this->assertSame($this->mongoLogger, $this->subscriber->getLogger());
    }

    /**
     * Test getLogger throws when no logger is attached.
     *
     * @return void
     */
    public function testGetLoggerThrowsWhenEmpty(): void
    {
        $subscriber = new CommandSubscriber();

        $this->expectException(RuntimeException::class);
        $subscriber->getLogger();
    }

    /**
     * Test detach without a monitor does nothing.
     *
     * @return void
     */
    public function testDetachWithoutMonitorDoesNothing(): void
    {
        CommandSubscriber::resetMonitor();
        CommandSubscriber::detach($this->mongoLogger);

        $this->assertFalse($this->subscriber->isEnabled());
    }

    /**
     * Test detach of the last logger disables the monitor.
     *
     * Uses fake started/succeeded events only; no live server traffic.
     *
     * @return void
     */
    public function testDetachLastLoggerDisablesMonitor(): void
    {
        $this->assertTrue($this->subscriber->isEnabled());

        CommandSubscriber::detach($this->mongoLogger);

        $this->assertFalse($this->subscriber->isEnabled());
        $this->assertSame(0, $this->subscriber->loggerCount());
    }

    /**
     * Test disable is idempotent when already disabled.
     *
     * @return void
     */
    public function testDisableIsIdempotent(): void
    {
        $subscriber = new CommandSubscriber();
        $subscriber->disable();

        $this->assertFalse($subscriber->isEnabled());

        $subscriber->disable();

        $this->assertFalse($subscriber->isEnabled());
    }

    /**
     * Test enable then disable round-trips without a server.
     *
     * @return void
     */
    public function testEnableThenDisable(): void
    {
        $subscriber = new CommandSubscriber();

        try {
            $subscriber->enable();
            $this->assertTrue($subscriber->isEnabled());

            $subscriber->disable();
            $this->assertFalse($subscriber->isEnabled());
        } finally {
            $subscriber->disable();
        }
    }

    /**
     * Test commandStarted stores metadata for a later succeeded callback.
     *
     * @return void
     */
    public function testCommandStartedStoresMetadata(): void
    {
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger(new MemoryLogger())]);
        $started = self::makeStartedEvent('req-store', ['find' => 'items'], 'mydb');
        $subscriber->commandStarted($started);

        $prop = $ref->getProperty('started');
        $stored = $prop->getValue($subscriber);

        $this->assertArrayHasKey('req-store', $stored);
        $this->assertSame(['find' => 'items'], $stored['req-store']['command']);
        $this->assertSame('mydb', $stored['req-store']['database']);
    }

    /**
     * Test commandSucceeded ignores events when no logger is attached.
     *
     * @return void
     */
    public function testCommandStartedIgnoresWhenNoLoggers(): void
    {
        $subscriber = new CommandSubscriber();
        $subscriber->commandStarted(self::makeStartedEvent('req-none', ['find' => 'items'], 'mydb'));

        $ref = new ReflectionClass($subscriber);
        $prop = $ref->getProperty('started');
        $this->assertSame([], $prop->getValue($subscriber));
    }

    /**
     * Test commandSucceeded logs with collection and numReturn from firstBatch.
     *
     * The wrapped logger receives the JSON payload as message and the
     * subscriber context (collection/numReturn/database) as context.
     *
     * @return void
     */
    public function testCommandSucceededLogsFind(): void
    {
        $inner = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $loggers = $ref->getProperty('loggers');
        $loggers->setValue($subscriber, [1 => new MongoLogger($inner)]);

        $subscriber->commandStarted(self::makeStartedEvent('req-ok', ['find' => 'items'], 'mydb'));
        $subscriber->commandSucceeded(
            self::makeSucceededEvent('req-ok', 'mydb', (object)['cursor' => ['firstBatch' => [1, 2]]], 1500),
        );

        $this->assertCount(1, $inner->records);
        [$level, $message, $context] = $inner->records[0];
        $this->assertSame(LogLevel::DEBUG, $level);
        $this->assertStringContainsString('"find"', (string)$message);
        $this->assertSame('items', $context['collection']);
        $this->assertSame(2, $context['numReturn']);
        $this->assertSame('mydb', $context['database']);
    }

    /**
     * Test commandSucceeded skips when no started metadata exists.
     *
     * @return void
     */
    public function testCommandSucceededSkipsWithoutMeta(): void
    {
        $inner = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger($inner)]);

        $subscriber->commandSucceeded(
            self::makeSucceededEvent('req-missing', 'mydb', (object)['n' => 1], 1000),
        );

        $this->assertSame([], $inner->records);
    }

    /**
     * Test commandSucceeded skips when no logger is attached.
     *
     * Stores metadata first, then clears loggers to hit the
     * "meta present but no loggers" branch and assert state is cleared.
     *
     * @return void
     */
    public function testCommandSucceededSkipsWithoutLoggers(): void
    {
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger(new MemoryLogger())]);
        $subscriber->commandStarted(self::makeStartedEvent('req-nolog', ['find' => 'items'], 'mydb'));

        $loggers = $ref->getProperty('loggers');
        $loggers->setValue($subscriber, []);

        $subscriber->commandSucceeded(
            self::makeSucceededEvent('req-nolog', 'mydb', (object)['n' => 1], 1000),
        );

        $started = $ref->getProperty('started')->getValue($subscriber);
        $this->assertSame([], $started);
    }

    /**
     * Test commandSucceeded extracts n/nModified/ok fallbacks and filters by database.
     *
     * @return void
     */
    public function testCommandSucceededNumReturnFallbacks(): void
    {
        foreach ([['n' => 3], ['nModified' => 2], ['ok' => 1], []] as $index => $reply) {
            $inner = new MemoryLogger();
            $subscriber = new CommandSubscriber();
            $ref = new ReflectionClass($subscriber);
            $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger($inner)]);

            $requestId = 'req-fb-' . $index;
            $subscriber->commandStarted(self::makeStartedEvent($requestId, ['update' => 'items'], 'mydb'));
            $subscriber->commandSucceeded(
                self::makeSucceededEvent($requestId, 'mydb', (object)$reply, 1000),
            );

            $expected = 0;
            foreach (['n', 'nModified', 'ok'] as $key) {
                if (isset($reply[$key]) && is_numeric($reply[$key])) {
                    $expected = (int)$reply[$key];
                    break;
                }
            }

            $this->assertCount(1, $inner->records);
            $this->assertSame($expected, $inner->records[0][2]['numReturn']);
        }
    }

    /**
     * Test commandSucceeded skips loggers scoped to another database.
     *
     * @return void
     */
    public function testCommandSucceededFiltersByDatabase(): void
    {
        $matched = new MemoryLogger();
        $other = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [
            1 => new MongoLogger($matched, ['database' => 'mydb']),
            2 => new MongoLogger($other, ['database' => 'otherdb']),
        ]);

        $subscriber->commandStarted(self::makeStartedEvent('req-db', ['find' => 'items'], 'mydb'));
        $subscriber->commandSucceeded(
            self::makeSucceededEvent('req-db', 'mydb', (object)['n' => 1], 1000),
        );

        $this->assertCount(1, $matched->records);
        $this->assertCount(0, $other->records);
    }

    /**
     * Test extractCollection returns null for unknown commands.
     *
     * @return void
     */
    public function testCommandSucceededUnknownCommandCollectionNull(): void
    {
        $inner = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger($inner)]);

        $subscriber->commandStarted(self::makeStartedEvent('req-unknown', ['ping' => 1], 'mydb'));
        $subscriber->commandSucceeded(
            self::makeSucceededEvent('req-unknown', 'mydb', (object)['ok' => 1], 1000),
        );

        $this->assertCount(1, $inner->records);
        $this->assertNull($inner->records[0][2]['collection']);
    }

    /**
     * Test commandFailed logs the error with collection context.
     *
     * The wrapped logger receives the JSON payload as message and the
     * subscriber context (collection/error/database) as context.
     *
     * @return void
     */
    public function testCommandFailedLogsError(): void
    {
        $inner = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger($inner)]);

        $subscriber->commandStarted(self::makeStartedEvent('req-fail', ['find' => 'items'], 'mydb'));
        $subscriber->commandFailed(
            self::makeFailedEvent('req-fail', 'mydb', new RuntimeException('nope'), 2000),
        );

        $this->assertCount(1, $inner->records);
        [$level, $message, $context] = $inner->records[0];
        $this->assertSame(LogLevel::ERROR, $level);
        $this->assertStringContainsString('"find"', (string)$message);
        $this->assertSame('items', $context['collection']);
        $this->assertSame('nope', $context['error']);
        $this->assertSame('mydb', $context['database']);
    }

    /**
     * Test commandFailed skips when no started metadata exists.
     *
     * @return void
     */
    public function testCommandFailedSkipsWithoutMeta(): void
    {
        $inner = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger($inner)]);

        $subscriber->commandFailed(
            self::makeFailedEvent('req-nometa', 'mydb', new RuntimeException('boom'), 1000),
        );

        $this->assertSame([], $inner->records);
    }

    /**
     * Test commandFailed skips when no logger is attached and clears state.
     *
     * Stores metadata first, then clears loggers to hit the
     * "meta present but no loggers" branch.
     *
     * @return void
     */
    public function testCommandFailedSkipsWithoutLoggers(): void
    {
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [1 => new MongoLogger(new MemoryLogger())]);
        $subscriber->commandStarted(self::makeStartedEvent('req-faillog', ['find' => 'items'], 'mydb'));

        $ref->getProperty('loggers')->setValue($subscriber, []);

        $subscriber->commandFailed(
            self::makeFailedEvent('req-faillog', 'mydb', new RuntimeException('boom'), 1000),
        );

        $this->assertSame([], $ref->getProperty('started')->getValue($subscriber));
    }

    /**
     * Test commandFailed respects per-logger database scoping.
     *
     * @return void
     */
    public function testCommandFailedFiltersByDatabase(): void
    {
        $matched = new MemoryLogger();
        $other = new MemoryLogger();
        $subscriber = new CommandSubscriber();
        $ref = new ReflectionClass($subscriber);
        $ref->getProperty('loggers')->setValue($subscriber, [
            1 => new MongoLogger($matched, ['database' => 'mydb']),
            2 => new MongoLogger($other, ['database' => 'otherdb']),
        ]);

        $subscriber->commandStarted(self::makeStartedEvent('req-faildb', ['delete' => 'items'], 'mydb'));
        $subscriber->commandFailed(
            self::makeFailedEvent('req-faildb', 'mydb', new RuntimeException('gone'), 1000),
        );

        $this->assertCount(1, $matched->records);
        $this->assertCount(0, $other->records);
        $this->assertSame('items', $matched->records[0][2]['collection']);
    }

    /**
     * Test resetMonitor clears the shared instance.
     *
     * @return void
     */
    public function testResetMonitorClearsSharedInstance(): void
    {
        CommandSubscriber::resetMonitor();
        $first = CommandSubscriber::attach($this->mongoLogger);
        CommandSubscriber::resetMonitor();

        $second = CommandSubscriber::attach(new MongoLogger(new MemoryLogger()));

        $this->assertNotSame($first, $second);
        $this->assertSame(1, $second->loggerCount());
    }

    /**
     * Builds a fake CommandStartedEvent via reflection (no server needed).
     *
     * @param string $requestId Request id.
     * @param array<string, mixed> $command Command document.
     * @param string $database Database name.
     * @return \MongoDB\Driver\Monitoring\CommandStartedEvent
     */
    protected static function makeStartedEvent(
        string $requestId,
        array $command,
        string $database,
    ): CommandStartedEvent {
        $ref = new ReflectionClass(CommandStartedEvent::class);
        /** @var \MongoDB\Driver\Monitoring\CommandStartedEvent $event */
        $event = $ref->newInstanceWithoutConstructor();
        $set = static function (string $prop, mixed $value) use ($ref, $event): void {
            $ref->getProperty($prop)->setValue($event, $value);
        };
        $set('host', '127.0.0.1');
        $set('port', 27017);
        $set('commandName', (string)array_key_first($command));
        $set('databaseName', $database);
        $set('command', (object)$command);
        $set('operationId', 'op1');
        $set('requestId', $requestId);

        return $event;
    }

    /**
     * Builds a fake CommandSucceededEvent via reflection (no server needed).
     *
     * @param string $requestId Request id.
     * @param string $database Database name.
     * @param object $reply Reply document.
     * @param int $durationMicros Duration in microseconds.
     * @return \MongoDB\Driver\Monitoring\CommandSucceededEvent
     */
    protected static function makeSucceededEvent(
        string $requestId,
        string $database,
        object $reply,
        int $durationMicros = 1000,
    ): CommandSucceededEvent {
        $ref = new ReflectionClass(CommandSucceededEvent::class);
        /** @var \MongoDB\Driver\Monitoring\CommandSucceededEvent $event */
        $event = $ref->newInstanceWithoutConstructor();
        $set = static function (string $prop, mixed $value) use ($ref, $event): void {
            $ref->getProperty($prop)->setValue($event, $value);
        };
        $set('host', '127.0.0.1');
        $set('port', 27017);
        $set('commandName', 'find');
        $set('databaseName', $database);
        $set('duration', $durationMicros);
        $set('reply', $reply);
        $set('operationId', 'op1');
        $set('requestId', $requestId);

        return $event;
    }

    /**
     * Builds a fake CommandFailedEvent via reflection (no server needed).
     *
     * @param string $requestId Request id.
     * @param string $database Database name.
     * @param \Throwable $error Failure reason.
     * @param int $durationMicros Duration in microseconds.
     * @return \MongoDB\Driver\Monitoring\CommandFailedEvent
     */
    protected static function makeFailedEvent(
        string $requestId,
        string $database,
        Throwable $error,
        int $durationMicros = 1000,
    ): CommandFailedEvent {
        $ref = new ReflectionClass(CommandFailedEvent::class);
        /** @var \MongoDB\Driver\Monitoring\CommandFailedEvent $event */
        $event = $ref->newInstanceWithoutConstructor();
        $set = static function (string $prop, mixed $value) use ($ref, $event): void {
            $ref->getProperty($prop)->setValue($event, $value);
        };
        $set('host', '127.0.0.1');
        $set('port', 27017);
        $set('commandName', 'find');
        $set('databaseName', $database);
        $set('duration', $durationMicros);
        $set('error', $error instanceof Exception ? $error : new RuntimeException($error->getMessage(), 0, $error));
        $set('reply', (object)[]);
        $set('operationId', 'op1');
        $set('requestId', $requestId);

        return $event;
    }
}
