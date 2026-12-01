<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Middleware;

use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Core\Plugin;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Middleware\PendingMigrationsMiddleware;
use Migrator\MigratorPlugin;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Tests the Mongo pending-migrations middleware.
 *
 * The middleware fails fast in debug mode so the app never runs against a
 * stale validator or index set.
 */
#[CoversClass(PendingMigrationsMiddleware::class)]
class PendingMigrationsMiddlewareTest extends TestCase
{
    /**
     * @var mixed Previous debug value
     */
    protected mixed $debug = null;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->debug = Configure::read('debug');
        Configure::write('debug', true);

        ConnectionManager::get('test_mongo')->getCollection('cake_migrations')->deleteMany([]);
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ConnectionManager::get('test_mongo')->getCollection('cake_migrations')->deleteMany([]);
        Configure::write('debug', $this->debug);

        parent::tearDown();
    }

    /**
     * Builds a handler returning an empty response.
     *
     * @return \Psr\Http\Server\RequestHandlerInterface
     */
    protected function passthroughHandler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };
    }

    /**
     * Test pending migrations throw a 503 with the mongo command.
     *
     * @return void
     */
    public function testPendingMigrationsFail(): void
    {
        $middleware = new PendingMigrationsMiddleware([
            'connection' => 'test_mongo',
            'source' => 'ManagerMigrations',
        ]);

        $this->expectException(CakeException::class);
        $this->expectExceptionCode(503);
        $this->expectExceptionMessage('Pending migrations need to be run');

        $middleware->process(new ServerRequest(), $this->passthroughHandler());
    }

    /**
     * Test a clean source passes the request through.
     *
     * @return void
     */
    public function testNoPendingMigrationsSuccess(): void
    {
        $middleware = new PendingMigrationsMiddleware([
            'connection' => 'test_mongo',
            'source' => 'Nomigrations',
        ]);

        $result = $middleware->process(new ServerRequest(), $this->passthroughHandler());

        $this->assertInstanceOf(Response::class, $result);
    }

    /**
     * Test the skip query key bypasses the check.
     *
     * @return void
     */
    public function testSkipped(): void
    {
        $middleware = new PendingMigrationsMiddleware([
            'connection' => 'test_mongo',
            'source' => 'ManagerMigrations',
        ]);

        $request = new ServerRequest(['query' => ['skip-middleware-check' => '1']]);
        $result = $middleware->process($request, $this->passthroughHandler());

        $this->assertInstanceOf(Response::class, $result);
    }

    /**
     * Test debug off bypasses the check.
     *
     * @return void
     */
    public function testDebugOffBypasses(): void
    {
        Configure::write('debug', false);

        $middleware = new PendingMigrationsMiddleware([
            'connection' => 'test_mongo',
            'source' => 'ManagerMigrations',
        ]);

        $result = $middleware->process(new ServerRequest(), $this->passthroughHandler());

        $this->assertInstanceOf(Response::class, $result);
    }

    /**
     * Test a plugin without a MongoMigrations folder passes through.
     *
     * @return void
     */
    public function testPluginWithoutMigrationsPasses(): void
    {
        if (!class_exists(MigratorPlugin::class)) {
            require_once ROOT . DS . 'tests' . DS . 'test_app' . DS . 'Plugin' . DS . 'Migrator' . DS . 'src' . DS . 'MigratorPlugin.php';
        }

        Plugin::getCollection()->add(new MigratorPlugin([
            'name' => 'NoMongoMigrations',
            'path' => sys_get_temp_dir() . DIRECTORY_SEPARATOR,
        ]));

        try {
            $middleware = new PendingMigrationsMiddleware([
                'connection' => 'test_mongo',
                'source' => 'Nomigrations',
                'plugins' => ['NoMongoMigrations'],
            ]);

            $result = $middleware->process(new ServerRequest(), $this->passthroughHandler());

            $this->assertInstanceOf(Response::class, $result);
        } finally {
            Plugin::getCollection()->remove('NoMongoMigrations');
        }
    }

    /**
     * Test `plugins => true` resolves the loaded plugins.
     *
     * @return void
     */
    public function testPluginsTrueUsesLoadedPlugins(): void
    {
        if (!class_exists(MigratorPlugin::class)) {
            require_once ROOT . DS . 'tests' . DS . 'test_app' . DS . 'Plugin' . DS . 'Migrator' . DS . 'src' . DS . 'MigratorPlugin.php';
        }

        Plugin::getCollection()->add(new MigratorPlugin([
            'name' => 'Migrator',
            'path' => ROOT . DS . 'tests' . DS . 'test_app' . DS . 'Plugin' . DS . 'Migrator' . DS,
        ]));

        try {
            $middleware = new PendingMigrationsMiddleware([
                'connection' => 'test_mongo',
                'source' => 'Nomigrations',
                'plugins' => true,
            ]);

            $this->expectException(CakeException::class);
            $this->expectExceptionCode(503);
            $this->expectExceptionMessage('migrate -p Migrator');

            $middleware->process(new ServerRequest(), $this->passthroughHandler());
        } finally {
            Plugin::getCollection()->remove('Migrator');
        }
    }

    /**
     * Test `app => false` skips the app migration check.
     *
     * @return void
     */
    public function testAppDisabledSkipsAppCheck(): void
    {
        $middleware = new PendingMigrationsMiddleware([
            'connection' => 'test_mongo',
            'source' => 'ManagerMigrations',
            'app' => false,
        ]);

        $result = $middleware->process(new ServerRequest(), $this->passthroughHandler());

        $this->assertInstanceOf(Response::class, $result);
    }

    /**
     * Test a plugin with pending migrations fails with its own command.
     *
     * @return void
     */
    public function testPluginWithPendingMigrationsFail(): void
    {
        if (!class_exists(MigratorPlugin::class)) {
            require_once ROOT . DS . 'tests' . DS . 'test_app' . DS . 'Plugin' . DS . 'Migrator' . DS . 'src' . DS . 'MigratorPlugin.php';
        }

        Plugin::getCollection()->add(new MigratorPlugin([
            'name' => 'Migrator',
            'path' => ROOT . DS . 'tests' . DS . 'test_app' . DS . 'Plugin' . DS . 'Migrator' . DS,
        ]));

        try {
            $middleware = new PendingMigrationsMiddleware([
                'connection' => 'test_mongo',
                'source' => 'Nomigrations',
                'plugins' => ['Migrator'],
            ]);

            $this->expectException(CakeException::class);
            $this->expectExceptionCode(503);
            $this->expectExceptionMessage('migrate -p Migrator');

            $middleware->process(new ServerRequest(), $this->passthroughHandler());
        } finally {
            Plugin::getCollection()->remove('Migrator');
        }
    }
}
