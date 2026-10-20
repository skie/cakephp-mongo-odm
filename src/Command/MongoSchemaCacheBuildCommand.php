<?php
declare(strict_types=1);

namespace Crustum\Mongo\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\SchemaCache;
use Override;
use RuntimeException;

/**
 * Provides CLI tool for updating Mongo schema cache.
 *
 * @ported-from \Cake\Command\SchemacacheBuildCommand
 */
class MongoSchemaCacheBuildCommand extends Command
{
    /**
     * The default name added to the application command list.
     *
     * @return string
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'mongo schema_cache build';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Build all metadata caches for the Mongo connection.';
    }

    /**
     * Build metadata caches for a Mongo connection.
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io.
     * @return int|null The exit code or null for success.
     */
    #[Override]
    public function execute(): ?int
    {
        try {
            $connection = ConnectionManager::get((string)$this->args->getOption('connection'));
            if (!$connection instanceof Connection) {
                $this->io->error(sprintf(
                    'Connection `%s` is not a Mongo connection.',
                    $this->args->getOption('connection'),
                ));

                return static::CODE_ERROR;
            }

            $cache = new SchemaCache($connection);
        } catch (RuntimeException $runtimeException) {
            $this->io->error($runtimeException->getMessage());

            return static::CODE_ERROR;
        }
        $tables = $cache->build($this->args->getArgument('name'));
        foreach ($tables as $table) {
            $this->io->verbose(sprintf('Cached `%s`', $table));
        }
        $this->io->out('<success>Cache build complete</success>');
        return static::CODE_SUCCESS;
    }

    /**
     * Get the option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The option parser to update.
     * @return \Cake\Console\ConsoleOptionParser
     */
    #[Override]
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription([
            static::getDescription(),
            ' If a collection name is provided, only that collection will be cached.',
        ])->addOption('connection', [
            'help' => 'The connection to build metadata cache data for.',
            'short' => 'c',
            'default' => 'mongo',
        ])->addArgument('name', [
            'help' => 'A specific collection you want to refresh cached data for.',
            'required' => false,
        ]);

        return $parser;
    }
}
