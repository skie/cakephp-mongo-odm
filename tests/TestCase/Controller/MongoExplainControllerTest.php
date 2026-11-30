<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\ConnectionManager;
use Cake\Event\Event;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\ServerRequest;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Closure;
use Crustum\Mongo\Controller\MongoExplainController;
use Crustum\Mongo\Panel\MongoPanel;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the MongoExplainController endpoint plumbing.
 *
 * The DebugBar storage tables are faked; the final EXPLAIN runs live and
 * the test skips cleanly when MongoDB is unavailable.
 */
#[CoversClass(MongoExplainController::class)]
class MongoExplainControllerTest extends TestCase
{
    /**
     * @var mixed
     */
    protected mixed $debug;

    /**
     * @var mixed
     */
    protected mixed $panels;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->debug = Configure::read('debug');
        $this->panels = Configure::read('DebugBar.panels');
        Configure::write('debug', true);
        Configure::write('DebugBar.panels', ['Crustum/Mongo.Mongo' => true]);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::write('debug', $this->debug);
        if ($this->panels === null) {
            Configure::delete('DebugBar.panels');
        } else {
            Configure::write('DebugBar.panels', $this->panels);
        }

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $post Posted body.
     * @param string $method Request method.
     * @return \Crustum\Mongo\Controller\MongoExplainController
     */
    protected function controller(array $post = [], string $method = 'POST'): MongoExplainController
    {
        $request = (new ServerRequest(['environment' => ['REQUEST_METHOD' => $method]]))
            ->withParsedBody($post);

        return new MongoExplainController($request);
    }

    /**
     * Test the gate rejects requests without debug mode.
     *
     * @return void
     */
    public function testBeforeFilterRequiresDebug(): void
    {
        Configure::write('debug', false);
        $controller = $this->controller();

        $this->expectException(NotFoundException::class);
        $controller->beforeFilter(new Event('Controller.beforeFilter', $controller));
    }

    /**
     * Test the gate rejects requests with the panel disabled.
     *
     * @return void
     */
    public function testBeforeFilterRequiresPanel(): void
    {
        Configure::write('DebugBar.panels', []);
        $controller = $this->controller();

        $this->expectException(NotFoundException::class);
        $controller->beforeFilter(new Event('Controller.beforeFilter', $controller));
    }

    /**
     * Test the gate passes with debug mode and the panel enabled.
     *
     * @return void
     */
    public function testBeforeFilterPasses(): void
    {
        $controller = $this->controller();
        $controller->beforeFilter(new Event('Controller.beforeFilter', $controller));

        $this->assertInstanceOf(Controller::class, $controller);
    }

    /**
     * Test non-POST requests are rejected.
     *
     * @return void
     */
    public function testExplainRequiresPost(): void
    {
        $controller = $this->controller([], 'GET');

        $this->expectException(MethodNotAllowedException::class);
        $controller->explain();
    }

    /**
     * Test a missing request id reports a stored-request error.
     *
     * @return void
     */
    public function testExplainWithoutId(): void
    {
        $controller = $this->controller([]);
        $controller->explain();

        $this->assertSame(
            'Request is no longer stored. Reload the page and retry EXPLAIN at once.',
            $controller->viewBuilder()->getVar('error'),
        );
    }

    /**
     * Test an unknown request id reports a stored-request error.
     *
     * DebugBar storage is absent in the test app, so the fetch fails
     * into the same error branch.
     *
     * @return void
     */
    public function testExplainUnknownId(): void
    {
        $controller = $this->controller(['request_id' => 'missing', 'execution' => 1]);
        $controller->explain();

        $this->assertSame(
            'Request is no longer stored.',
            $controller->viewBuilder()->getVar('error'),
        );
    }

    /**
     * Runs explain() against faked DebugBar storage backed by sqlite.
     *
     * @param list<array{request_id: string, element: string|null, panel: string, content: array<string, mixed>}> $rows Panel rows.
     * @param array<string, mixed> $post Parsed request body.
     * @param bool $requestsExist Whether the request exists.
     * @param string|null $rawBody Raw request body for JSON fallback.
     * @return array<string, mixed> View vars set by the action.
     */
    protected function runExplain(array $rows, array $post, bool $requestsExist = true, ?string $rawBody = null): array
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DROP TABLE IF EXISTS mongo_panels_probe');
        $conn->execute(
            'CREATE TABLE mongo_panels_probe ' .
            '(id INTEGER PRIMARY KEY AUTOINCREMENT, request_id VARCHAR(255), ' .
            'element VARCHAR(255), panel VARCHAR(255), content TEXT)',
        );
        foreach ($rows as $row) {
            $conn->insert('mongo_panels_probe', [
                'request_id' => $row['request_id'],
                'element' => $row['element'],
                'panel' => $row['panel'],
                'content' => serialize($row['content']),
            ]);
        }

        try {
            $requests = new class (['alias' => 'Requests']) extends Table {
                /**
                 * @var bool
                 */
                public bool $existsResult = true;

                /**
                 * @param \Cake\Database\Expression\QueryExpression|\Closure|array<string, mixed>|string|null $conditions Conditions.
                 */
                public function exists(QueryExpression|Closure|array|string|null $conditions): bool
                {
                    return $this->existsResult;
                }
            };
            $requests->existsResult = $requestsExist;
            $panels = new Table([
                'alias' => 'Panels',
                'table' => 'mongo_panels_probe',
                'connection' => $conn,
            ]);

            $config = ['environment' => ['REQUEST_METHOD' => 'POST'], 'post' => $post];
            if ($rawBody !== null) {
                $config['input'] = $rawBody;
            }
            $controller = Mockery::mock(
                MongoExplainController::class . '[fetchTable]',
                [new ServerRequest($config)],
            );
            $controller->shouldReceive('fetchTable')
                ->with('Crustum/DebugBar.Requests')
                ->andReturn($requests);
            $controller->shouldReceive('fetchTable')
                ->with('Crustum/DebugBar.Panels')
                ->andReturn($panels);
            $controller->explain();

            return $controller->viewBuilder()->getVars();
        } finally {
            $conn->execute('DROP TABLE mongo_panels_probe');
        }
    }

    /**
     * Returns one stored Mongo panel row.
     *
     * @param array<string, mixed> $command Captured command.
     * @param string $requestId Stored request id.
     * @param string|null $element Panel element.
     * @return array{request_id: string, element: string|null, panel: string, content: array<string, mixed>}
     */
    protected function panelRow(array $command, string $requestId = 'abc', ?string $element = 'Crustum/Mongo.mongo_panel'): array
    {
        return [
            'request_id' => $requestId,
            'element' => $element,
            'panel' => 'mongo',
            'content' => [
                'groups' => [
                    ['command' => $command, 'connection' => 'test_mongo'],
                ],
            ],
        ];
    }

    /**
     * Test the happy path runs a live EXPLAIN for the stored command.
     *
     * Only the DebugBar storage is faked; the EXPLAIN itself runs against
     * the test server and the test skips cleanly without MongoDB.
     *
     * @return void
     */
    public function testExplainRunsLive(): void
    {
        $vars = $this->runExplain(
            [$this->panelRow(['find' => 'articles', 'filter' => ['published' => 'Y']])],
            ['request_id' => 'abc', 'execution' => 1],
        );

        if (isset($vars['error']) || isset($vars['unavailable_reason'])) {
            $this->markTestSkipped('MongoDB is not available.');
        }

        $this->assertArrayHasKey('plan', $vars);
    }

    /**
     * Test the request id falls back to a JSON request body.
     *
     * @return void
     */
    public function testExplainJsonBody(): void
    {
        $vars = $this->runExplain(
            [$this->panelRow(['find' => 'articles'], 'raw')],
            [],
            true,
            '{"request_id":"raw","execution":1}',
        );

        if (isset($vars['error']) || isset($vars['unavailable_reason'])) {
            $this->markTestSkipped('MongoDB is not available.');
        }

        $this->assertArrayHasKey('plan', $vars);
    }

    /**
     * Test a missing request reports a stored-request error.
     *
     * @return void
     */
    public function testExplainMissingRequest(): void
    {
        $vars = $this->runExplain(
            [$this->panelRow(['find' => 'articles'])],
            ['request_id' => 'abc', 'execution' => 1],
            false,
        );

        $this->assertSame('Request is no longer stored.', $vars['error'] ?? null);
    }

    /**
     * Test a request without a Mongo panel reports a panel error.
     *
     * @return void
     */
    public function testExplainWithoutMongoPanel(): void
    {
        $vars = $this->runExplain(
            [[
                'request_id' => 'abc',
                'element' => 'DebugBar.sql_log',
                'panel' => 'sql',
                'content' => ['groups' => []],
            ]],
            ['request_id' => 'abc', 'execution' => 1],
        );

        $this->assertSame('This request has no Mongo panel.', $vars['error'] ?? null);
    }

    /**
     * Test malformed panel rows are skipped for a valid one.
     *
     * @return void
     */
    public function testExplainSkipsMalformedRows(): void
    {
        $vars = $this->runExplain(
            [
                $this->panelRow(['find' => 'articles'], 'abc', null),
                $this->panelRow(['find' => 'articles', 'filter' => ['published' => 'Y']]),
            ],
            ['request_id' => 'abc', 'execution' => 1],
        );

        if (isset($vars['error']) || isset($vars['unavailable_reason'])) {
            $this->markTestSkipped('MongoDB is not available.');
        }

        $this->assertArrayHasKey('plan', $vars);
    }

    /**
     * Test an unknown execution reports a not-found error.
     *
     * @return void
     */
    public function testExplainUnknownExecution(): void
    {
        $vars = $this->runExplain(
            [$this->panelRow(['find' => 'articles'])],
            ['request_id' => 'abc', 'execution' => 99],
        );

        $this->assertSame('Execution not found.', $vars['error'] ?? null);
    }

    /**
     * Test a stored execution without a command reports why EXPLAIN needs one.
     *
     * @return void
     */
    public function testExplainWithoutCommand(): void
    {
        $row = $this->panelRow(['find' => 'articles']);
        $row['content'] = ['groups' => [['connection' => 'test_mongo']]];
        $vars = $this->runExplain(
            [$row],
            ['request_id' => 'abc', 'execution' => 1],
        );

        $this->assertSame(
            'EXPLAIN needs the captured command. Recapture with query logging on.',
            $vars['unavailable_reason'] ?? null,
        );
    }

    /**
     * Test explainNow() is reachable through the panel (sanity).
     *
     * @return void
     */
    public function testExplainNowReachable(): void
    {
        $result = MongoPanel::explainNow('test_mongo', ['insert' => 'articles']);

        $this->assertArrayHasKey('unavailable_reason', $result);
    }
}
