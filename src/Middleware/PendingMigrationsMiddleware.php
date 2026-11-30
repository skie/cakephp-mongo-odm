<?php
declare(strict_types=1);

namespace Crustum\Mongo\Middleware;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Core\InstanceConfigTrait;
use Cake\Core\Plugin;
use Crustum\Mongo\Migration\Config\ConfigInterface;
use Crustum\Mongo\Migration\Migration\Manager;
use Crustum\Mongo\Migration\Migration\ManagerFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Blocks requests with HTTP 503 while Mongo migrations are pending.
 *
 * Development fail-fast so the app never runs against a stale validator or
 * index set: apply `mongo migrations migrate` (optionally `-p Plugin`) and
 * retry. Skipped when debug is off or `?skip-middleware-check` is present.
 * Mirrors `Migrations\Middleware\PendingMigrationsMiddleware` without the SQL
 * bits (no `database` option juggling, no phinxlog names).
 *
 * @inspired-by \Migrations\Middleware\PendingMigrationsMiddleware
 */
class PendingMigrationsMiddleware implements MiddlewareInterface
{
    use InstanceConfigTrait;

    /**
     * Query key that skips the check.
     */
    protected const SKIP_QUERY_KEY = 'skip-middleware-check';

    /**
     * Default config.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'connection' => 'mongo',
        'source' => null,
        'app' => null,
        'plugins' => null,
    ];

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Middleware config
     */
    public function __construct(array $config = [])
    {
        if (!empty($config['plugins']) && $config['plugins'] === true) {
            $config['plugins'] = Plugin::loaded();
        }

        $this->setConfig($config);
    }

    /**
     * Process method.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler The request handler
     * @throws \Cake\Core\Exception\CakeException When migrations are pending
     * @return \Psr\Http\Message\ResponseInterface A response
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!Configure::read('debug') || $this->isSkipped($request)) {
            return $handler->handle($request);
        }

        $pendingMigrations = $this->pendingMigrations();
        if ($pendingMigrations === []) {
            return $handler->handle($request);
        }

        $message = sprintf('Pending migrations need to be run for %s:', implode(', ', array_keys($pendingMigrations))) . PHP_EOL;
        $message .= '`' . implode('`,' . PHP_EOL . '`', $pendingMigrations) . '`';

        throw new CakeException($message, 503);
    }

    /**
     * Lists pending migration commands per scope.
     *
     * @return array<string, string>
     */
    protected function pendingMigrations(): array
    {
        $pending = [];
        if (!$this->checkAppMigrations()) {
            $pending['app'] = 'bin/cake mongo migrations migrate';
        }

        /** @var array<string> $plugins */
        $plugins = (array)$this->getConfig('plugins');
        foreach ($plugins as $plugin) {
            if (!$this->checkPluginMigrations($plugin)) {
                $pending[$plugin] = 'bin/cake mongo migrations migrate -p ' . $plugin;
            }
        }

        return $pending;
    }

    /**
     * Checks the app migrations.
     *
     * @return bool
     */
    protected function checkAppMigrations(): bool
    {
        if ($this->getConfig('app') === false) {
            return true;
        }

        $source = $this->getConfig('source');
        $manager = $this->getManager(is_string($source) ? $source : ConfigInterface::DEFAULT_MIGRATION_FOLDER);

        foreach ($manager->getMigrations() as $migration) {
            if (!$manager->isMigrated($migration->getVersion())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks one plugin's migrations.
     *
     * @param string $plugin Plugin name
     * @return bool
     */
    protected function checkPluginMigrations(string $plugin): bool
    {
        $pluginPath = Plugin::path($plugin) . 'config' . DIRECTORY_SEPARATOR . 'MongoMigrations' . DIRECTORY_SEPARATOR;
        if (!is_dir($pluginPath)) {
            return true;
        }

        $manager = $this->getManager(ConfigInterface::DEFAULT_MIGRATION_FOLDER, $plugin);

        foreach ($manager->getMigrations() as $migration) {
            if (!$manager->isMigrated($migration->getVersion())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Builds a manager reusing the tested factory path resolution.
     *
     * @param string|null $source Migration source folder, if any
     * @param string|null $plugin Plugin name, if any
     * @return \Crustum\Mongo\Migration\Migration\Manager
     */
    protected function getManager(?string $source = null, ?string $plugin = null): Manager
    {
        $factory = new ManagerFactory([
            'plugin' => $plugin,
            'source' => $source,
            'connection' => $this->getConfig('connection'),
        ]);

        return $factory->createManager($this->getIo());
    }

    /**
     * Console IO for the manager (stubbed; no output is produced on success).
     *
     * @return \Cake\Console\ConsoleIo
     */
    protected function getIo(): ConsoleIo
    {
        return new ConsoleIo(
            new StubConsoleOutput(),
            new StubConsoleOutput(),
            new StubConsoleInput([]),
        );
    }

    /**
     * Checks the skip query parameter.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request
     * @return bool
     */
    protected function isSkipped(ServerRequestInterface $request): bool
    {
        $params = $request->getQueryParams();

        return isset($params[static::SKIP_QUERY_KEY]);
    }
}
