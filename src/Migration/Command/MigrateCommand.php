<?php
declare(strict_types=1);

/**
 * Ported and adapted from cakephp/migrations (MIT License).
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc.
 * @license https://www.opensource.org/licenses/mit-license.php MIT License
 */

namespace Crustum\Mongo\Migration\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Event\EventDispatcherTrait;
use Crustum\Mongo\Migration\Config\ConfigInterface;
use Crustum\Mongo\Migration\Migration\ManagerFactory;
use DateTime;
use LogicException;
use Override;
use Throwable;

/**
 * Migrate command runs migrations.
 *
 * @ported-from \Migrations\Command\MigrateCommand
 */
class MigrateCommand extends Command
{
    use EventDispatcherTrait;

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Run un-applied migrations.';
    }

    /**
     * The default name added to the application command list.
     *
     * @return string
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'mongo migrations migrate';
    }

    /**
     * Configure the option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The option parser to configure
     * @return \Cake\Console\ConsoleOptionParser
     */
    #[Override]
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription([
            'Apply migrations to a Mongo datasource',
            '',
            'Will run all available migrations, optionally up to a specific version',
            '',
            '<info>migrations migrate --connection secondary</info>',
            '<info>migrations migrate --connection secondary --target 003</info>',
        ])->addOption('plugin', [
            'short' => 'p',
            'help' => 'The plugin to run migrations for',
        ])->addOption('connection', [
            'short' => 'c',
            'help' => 'The datasource connection to use',
            'default' => 'mongo',
        ])->addOption('source', [
            'short' => 's',
            'default' => ConfigInterface::DEFAULT_MIGRATION_FOLDER,
            'help' => 'The folder where your migrations are',
        ])->addOption('target', [
            'short' => 't',
            'help' => 'The target version to migrate to',
        ])->addOption('date', [
            'short' => 'd',
            'help' => 'The date to migrate to',
        ])->addOption('count', [
            'short' => 'k',
            'help' => 'The number of migrations to run',
        ])->addOption('fake', [
            'help' => "Mark any migrations selected as run, but don't actually execute them",
            'boolean' => true,
        ])->addOption('no-lock', [
            'help' => 'If present, no lock file will be generated after migrating',
            'boolean' => true,
        ]);

        return $parser;
    }

    /**
     * Execute the command.
     *
     * @param \Cake\Console\Arguments $args The command arguments
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null The exit code or null for success
     */
    public function execute(): ?int
    {
        $event = $this->dispatchEvent('Migration.beforeMigrate');
        if ($event->isStopped()) {
            return $event->getResult() ? self::CODE_SUCCESS : self::CODE_ERROR;
        }
        $result = $this->executeMigrations();
        $this->dispatchEvent('Migration.afterMigrate');
        return $result;
    }

    /**
     * Execute migrations based on console inputs.
     *
     * @param \Cake\Console\Arguments $args The command arguments
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null The exit code or null for success
     */
    protected function executeMigrations(): ?int
    {
        $version = $this->args->getOption('target') !== null ? (int)$this->args->getOption('target') : null;
        $date = $this->args->getOption('date');
        $fake = (bool)$this->args->getOption('fake');
        $count = $this->args->getOption('count') !== null ? (int)$this->args->getOption('count') : null;
        if ($count !== null && $count < 1) {
            throw new LogicException('Count must be > 0.');
        }
        if ($count && $date) {
            throw new LogicException('Can only use one of `--count` or `--date` options at a time.');
        }
        if ($version && $date) {
            throw new LogicException('Can only use one of `--version` or `--date` options at a time.');
        }
        $factory = new ManagerFactory([
            'plugin' => $this->args->getOption('plugin'),
            'source' => $this->args->getOption('source'),
            'connection' => $this->args->getOption('connection'),
        ]);
        $manager = $factory->createManager($this->io);
        $config = $manager->getConfig();
        $this->io->verbose('<info>using connection</info> ' . $this->args->getOption('connection'));
        $this->io->verbose('<info>using paths</info> ' . $config->getMigrationPath());
        $this->io->verbose('<info>ordering by</info> ' . $config->getVersionOrder() . ' time');
        if ($fake) {
            $this->io->out('<warning>warning</warning> performing fake migrations');
        }
        try {
            $start = microtime(true);
            if ($date !== null) {
                $manager->migrateToDateTime(new DateTime((string)$date), $fake);
            } else {
                $manager->migrate($version, $fake, $count);
            }

            $end = microtime(true);
        } catch (Throwable $throwable) {
            $this->io->err('<error>' . $throwable->getMessage() . '</error>');
            $this->io->verbose($throwable->getTraceAsString());

            return self::CODE_ERROR;
        }
        $this->io->comment('All Done. Took ' . sprintf('%.4fs', $end - $start));
        $this->io->out('');
        // Run dump command to generate lock file
        if (!$this->args->getOption('no-lock')) {
            $this->io->verbose('');
            $this->io->verbose('Dumping the current schema of the database to be used while baking a diff');
            $this->io->verbose('');

            $newArgs = DumpCommand::extractArgs($this->args);
            $exitCode = $this->executeCommand(DumpCommand::class, $newArgs);
        }
        return $exitCode ?? self::CODE_SUCCESS;
    }
}
