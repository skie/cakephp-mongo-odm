<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Panel;

use Cake\Core\Exception\CakeException;
use Cake\Log\Log;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Panel\MongoCaptureLog;
use Crustum\Mongo\Panel\MongoPanel;
use MongoDB\BSON\Binary;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\MaxKey;
use MongoDB\BSON\MinKey;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\Regex;
use MongoDB\BSON\Timestamp;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Model\BSONDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

/**
 * Tests the MongoPanel debug panel and the MongoCaptureLog engine.
 */
#[CoversClass(MongoPanel::class)]
#[CoversClass(MongoCaptureLog::class)]
class MongoPanelTest extends TestCase
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        MongoPanel::clear();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        MongoPanel::clear();
        try {
            Log::drop('debugbar_mongo_capture');
        } catch (CakeException) {
            // Engine was never registered.
        }

        parent::tearDown();
    }

    /**
     * Test capture() records one row per command.
     *
     * @return void
     */
    public function testCaptureAndRecorded(): void
    {
        MongoPanel::capture([
            'command' => ['find' => 'articles', 'filter' => ['published' => 'Y']],
            'connection' => 'test_mongo',
            'database' => 'test_mongo_db',
            'collection' => 'articles',
            'took' => 2.5,
        ]);

        $recorded = MongoPanel::recorded();
        $this->assertCount(1, $recorded);
        $row = $recorded[0];
        $this->assertSame('find', $row['operation']);
        $this->assertSame('test_mongo', $row['connection']);
        $this->assertSame('test_mongo_db', $row['database']);
        $this->assertSame('articles', $row['collection']);
        $this->assertSame(2.5, $row['duration_ms']);
        $this->assertSame('2.5 ms', $row['duration_label']);
        $this->assertSame(['find' => 'articles', 'filter' => ['published' => 'Y']], $row['command']);
        $this->assertSame('sent', $row['status']);
    }

    /**
     * Test capture() ignores empty or missing commands.
     *
     * @return void
     */
    public function testCaptureIgnoresEmptyCommand(): void
    {
        MongoPanel::capture(['command' => []]);
        MongoPanel::capture(['command' => 'find articles']);
        MongoPanel::capture([]);

        $this->assertSame([], MongoPanel::recorded());
    }

    /**
     * Test capture() normalizes BSON and stdClass commands.
     *
     * @return void
     */
    public function testCaptureNormalizesBson(): void
    {
        $id = new ObjectId('507f1f77bcf86cd799439011');
        MongoPanel::capture([
            'command' => new BSONDocument(['find' => 'articles', '_id' => $id]),
            'connection' => 'test_mongo',
            'duration_ms' => 0.4,
        ]);

        $recorded = MongoPanel::recorded();
        $this->assertCount(1, $recorded);
        $this->assertSame(
            ['find' => 'articles', '_id' => ['$oid' => '507f1f77bcf86cd799439011']],
            $recorded[0]['command'],
        );
        $this->assertSame('400 µs', $recorded[0]['duration_label']);
    }

    /**
     * Test duration labels across units.
     *
     * @return void
     */
    public function testDurationLabels(): void
    {
        MongoPanel::capture(['command' => ['count' => 'a'], 'took' => 1500]);
        MongoPanel::capture(['command' => ['count' => 'b'], 'took' => 150]);
        MongoPanel::capture(['command' => ['count' => 'c']]);

        $recorded = MongoPanel::recorded();
        $this->assertSame('1.50 s', $recorded[0]['duration_label']);
        $this->assertSame('150 ms', $recorded[1]['duration_label']);
        $this->assertSame('0 µs', $recorded[2]['duration_label']);
    }

    /**
     * Test title, element name, events and summary.
     *
     * @return void
     */
    public function testMeta(): void
    {
        $panel = new MongoPanel();

        $this->assertSame('Mongo', $panel->title());
        $this->assertSame('Crustum/Mongo.mongo_panel', $panel->elementName());
        $this->assertSame([], $panel->implementedEvents());
        $this->assertSame('', $panel->summary());

        MongoPanel::capture(['command' => ['find' => 'a']]);
        MongoPanel::capture(['command' => ['find' => 'b']]);
        $this->assertSame('2 ops', $panel->summary());
    }

    /**
     * Test initialize() registers the capture log engine idempotently.
     *
     * @return void
     */
    public function testInitialize(): void
    {
        $panel = new MongoPanel();
        $panel->initialize();
        $panel->initialize();

        $config = Log::getConfig('debugbar_mongo_capture');
        $this->assertNotEmpty($config);
        $this->assertSame(MongoCaptureLog::class, $config['className']);
        $this->assertSame(MongoCaptureLog::SCOPES, $config['scopes'] ?? null);
    }

    /**
     * Test data() shapes groups, drains the inbox and builds facets.
     *
     * @return void
     */
    public function testData(): void
    {
        MongoPanel::capture([
            'command' => ['find' => 'articles'],
            'connection' => 'Default_Conn',
            'database' => 'db',
            'collection' => 'articles',
            'took' => 1,
        ]);

        $data = (new MongoPanel())->data();

        $this->assertSame([], MongoPanel::recorded());
        $this->assertSame(['count' => 1, 'attention' => 0], $data['summary']);
        $group = $data['groups'][0];
        $this->assertSame('mongo-1', $group['group_id']);
        $this->assertSame('find articles', $group['label']);
        $this->assertSame('sent connection:default-conn operation:find', $group['filter']);
        $this->assertStringContainsString('find', $group['search']);
        $this->assertStringContainsString('articles', $group['search']);
        $this->assertSame(
            ['connection:default-conn' => 'Default_Conn', 'operation:find' => 'find'],
            $group['filter_facets'],
        );
        $this->assertSame(
            ['connection' => ['connection:default-conn' => 'Default_Conn'], 'operation' => ['operation:find' => 'find']],
            $data['facets'],
        );
    }

    /**
     * Test timelineEvents() maps rows and skips rows without a start time.
     *
     * @return void
     */
    public function testTimelineEvents(): void
    {
        $panel = new MongoPanel();
        $events = $panel->timelineEvents([
            'groups' => [
                ['started' => 0, 'duration_ms' => 5, 'label' => 'skip', 'group_id' => 'mongo-0'],
                ['started' => 1010.0, 'duration_ms' => 5, 'label' => 'find articles', 'group_id' => 'mongo-1'],
            ],
        ], 1000.0);

        $this->assertCount(1, $events);
        $this->assertSame(10000.0, $events[0]['at']);
        $this->assertSame(5.0, $events[0]['duration_ms']);
        $this->assertSame('mongo', $events[0]['type']);
        $this->assertSame('mongo', $events[0]['panel']);
        $this->assertSame('mongo-1', $events[0]['ref']);
    }

    /**
     * Test the capture log engine forwards commands and ignores the rest.
     *
     * @return void
     */
    public function testCaptureLog(): void
    {
        $this->assertSame(['mongoQueriesLog', 'mongo.database.queries'], MongoCaptureLog::SCOPES);

        $engine = new MongoCaptureLog();
        $engine->log('debug', 'query', ['command' => ['find' => 'articles'], 'connection' => 'test_mongo']);
        $this->assertCount(1, MongoPanel::recorded());

        $engine->log('debug', 'query', ['command' => []]);
        $engine->log('debug', 'query', ['command' => 'find articles']);
        $engine->log('debug', 'query', []);
        $this->assertCount(1, MongoPanel::recorded());
    }

    /**
     * Test explainNow() gates non-read operations without touching the server.
     *
     * @return void
     */
    public function testExplainNowGatesWrites(): void
    {
        $result = MongoPanel::explainNow('test_mongo', ['insert' => 'articles']);

        $this->assertArrayHasKey('unavailable_reason', $result);
    }

    /**
     * Test explainNow() reports an error for an unknown connection.
     *
     * @return void
     */
    public function testExplainNowUnknownConnection(): void
    {
        $result = MongoPanel::explainNow('missing_connection_xyz', ['find' => 'articles']);

        $this->assertArrayHasKey('error', $result);
    }

    /**
     * Test explainNow() live against the test server.
     *
     * Skipped cleanly when MongoDB is unavailable; covers the BSON revival
     * and document normalization paths through real Extended JSON shapes.
     *
     * @return void
     */
    public function testExplainNowLive(): void
    {
        $probe = MongoPanel::explainNow('test_mongo', ['find' => 'articles', 'filter' => new stdClass()]);
        if (isset($probe['error'])) {
            $this->markTestSkipped('MongoDB is not available: ' . $probe['error']);
        }

        $id = new ObjectId('507f1f77bcf86cd799439011');
        $result = MongoPanel::explainNow('test_mongo', [
            'find' => 'articles',
            '$db' => 'test_mongo_db',
            'filter' => [
                '_id' => $id,
                'bin' => new Binary('payload', Binary::TYPE_GENERIC),
                'when' => new UTCDateTime(1700000000000),
                'price' => new Decimal128('1.5'),
                'name' => new Regex('^a'),
                'big' => new MaxKey(),
                'small' => new MinKey(),
                'stamp' => new Timestamp(1, 2),
                'ratio' => 1.5,
                'whenStr' => ['$date' => '2024-01-15T00:00:00Z'],
            ],
        ]);
        $this->assertArrayHasKey('plan', $result);
        $this->assertSame('explain', $result['mode']);
        $this->assertSame('MongoDB', $result['driver']);
        $this->assertNotEmpty($result['pretty']);

        $emptyDocs = MongoPanel::explainNow('test_mongo', [
            'find' => 'articles',
            'filter' => [],
            'sort' => [],
            'projection' => [],
            'cursor' => [],
        ]);
        $this->assertArrayHasKey('plan', $emptyDocs);

        $garbageDate = MongoPanel::explainNow('test_mongo', [
            'find' => 'articles',
            'filter' => ['when' => ['$date' => 'not-a-date']],
        ]);
        $this->assertTrue(isset($garbageDate['error']) || isset($garbageDate['plan']));

        $shapes = MongoPanel::explainNow('test_mongo', [
            'find' => 'articles',
            'filter' => [
                'a' => ['$numberLong' => '42'],
                'b' => ['$numberInt' => '7'],
                'c' => ['$regex' => '^a', '$options' => 'i'],
                'd' => ['$date' => 1700000000000],
                'e' => ['$date' => '1700000000000'],
                'f' => ['$oid' => 'not-an-objectid'],
            ],
        ]);
        $this->assertIsArray($shapes);

        $aggregateCursor = MongoPanel::explainNow('test_mongo', [
            'aggregate' => 'articles',
            'cursor' => [],
        ]);
        $this->assertIsArray($aggregateCursor);
    }

    /**
     * Test explainNow() reports an unavailable connection without a database.
     *
     * @return void
     */
    public function testExplainNowNonMongoConnection(): void
    {
        $result = MongoPanel::explainNow('test', ['find' => 'articles']);

        $this->assertArrayHasKey('unavailable_reason', $result);
    }
}
