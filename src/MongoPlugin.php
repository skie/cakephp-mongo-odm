<?php
declare(strict_types=1);

namespace Crustum\Mongo;

use Cake\Collection\Collection;
use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\PluginApplicationInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventManager;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\RouteBuilder;
use Crustum\Mongo\Command\MongoSchemaCacheBuildCommand;
use Crustum\Mongo\Command\MongoSchemaCacheClearCommand;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseSchema;
use Crustum\Mongo\Migration\Command\BakeMigrationCommand;
use Crustum\Mongo\Migration\Command\BakeMigrationDiffCommand;
use Crustum\Mongo\Migration\Command\BakeMigrationSnapshotCommand;
use Crustum\Mongo\Migration\Command\BakeSeedCommand;
use Crustum\Mongo\Migration\Command\BakeSimpleMigrationCommand;
use Crustum\Mongo\Migration\Command\DiffCommand;
use Crustum\Mongo\Migration\Command\DumpCommand;
use Crustum\Mongo\Migration\Command\MarkMigratedCommand;
use Crustum\Mongo\Migration\Command\MigrateCommand;
use Crustum\Mongo\Migration\Command\ResetCommand;
use Crustum\Mongo\Migration\Command\RollbackCommand;
use Crustum\Mongo\Migration\Command\SeedCommand;
use Crustum\Mongo\Migration\Command\SeedResetCommand;
use Crustum\Mongo\Migration\Command\SeedStatusCommand;
use Crustum\Mongo\Migration\Command\StatusCommand;
use Crustum\Mongo\Migration\Command\UpgradeCommand;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\View\Form\DocumentContext;
use Override;

/**
 * CakePHP Mongo ODM Plugin
 */
class MongoPlugin extends BasePlugin
{
    /**
     * @inheritDoc
     */
    #[Override]
    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);

        $collectionLocator = new CollectionLocator();
        FactoryLocator::add('Collection', $collectionLocator);
        FactoryLocator::add('Mongo', $collectionLocator);

        static::registerMcpTools();

        EventManager::instance()->on('View.beforeRender', function ($event): void {
            $view = $event->getSubject();
            $view->Form->addContextProvider('mongo', function ($request, array $data) {
                $first = null;
                if (is_iterable($data['entity'] ?? null)) {
                    $first = (new Collection($data['entity']))->first();
                }

                if (($data['entity'] ?? null) instanceof Document || $first instanceof Document) {
                    return new DocumentContext($request, $data);
                }
            });
        });
    }

    /**
     * Register the Mongo MCP tools with Ignis.
     *
     * Merges into `Ignis.mcp.tools.include` (never overwrites) so other
     * plugins (e.g. a future Panifex tool set) can append their own tools
     * the same way; `ToolRegistry` picks them all up.
     *
     * @return void
     */
    public static function registerMcpTools(): void
    {
        $included = Configure::read('Ignis.mcp.tools.include', []);

        if (!is_array($included)) {
            $included = [];
        }

        foreach ([MongoDatabaseSchema::class, MongoDatabaseQuery::class] as $tool) {
            if (!in_array($tool, $included, true)) {
                $included[] = $tool;
            }
        }

        Configure::write('Ignis.mcp.tools.include', $included);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function console(CommandCollection $commands): CommandCollection
    {
        $commands->add('mongo migrations migrate', MigrateCommand::class);
        $commands->add('mongo migrations rollback', RollbackCommand::class);
        $commands->add('mongo migrations status', StatusCommand::class);
        $commands->add('mongo migrations mark_migrated', MarkMigratedCommand::class);
        $commands->add('mongo migrations reset', ResetCommand::class);
        $commands->add('mongo migrations seed', SeedCommand::class);
        $commands->add('mongo migrations seed_status', SeedStatusCommand::class);
        $commands->add('mongo migrations seed_reset', SeedResetCommand::class);
        $commands->add('mongo migrations diff', DiffCommand::class);
        $commands->add('mongo migrations upgrade', UpgradeCommand::class);
        $commands->add('mongo schema dump', DumpCommand::class);
        $commands->add('mongo schema_cache build', MongoSchemaCacheBuildCommand::class);
        $commands->add('mongo schema_cache clear', MongoSchemaCacheClearCommand::class);
        $commands->add('bake mongo_migration', BakeMigrationCommand::class);
        $commands->add('bake mongo_migration_diff', BakeMigrationDiffCommand::class);
        $commands->add('bake mongo_migration_snapshot', BakeMigrationSnapshotCommand::class);
        $commands->add('bake mongo_migration_simple', BakeSimpleMigrationCommand::class);
        $commands->add('bake mongo_seed', BakeSeedCommand::class);

        return parent::console($commands);
    }
}
