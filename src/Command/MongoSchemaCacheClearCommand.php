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
 * Provides CLI tool for clearing Mongo schema cache.
 *
 * @ported-from \Cake\Command\SchemacacheClearCommand
 */
class MongoSchemaCacheClearCommand extends Command
{
    /**
     * The default name added to the application command list.
     *
     * @return string
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'mongo schema_cache clear';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Clear all metadata caches for the Mongo connection.';
    }

    /**
     * Clear metadata caches for a Mongo connection.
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
        $tables = $cache->clear($this->args->getArgument('name'));
        foreach ($tables as $table) {
            $this->io->verbose(sprintf('Cleared `%s`', $table));
        }
        $this->io->out('<success>Cache clear complete</success>');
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
            ' If a collection name is provided, only that collection will be cleared.',
        ])->addOption('connection', [
            'help' => 'The connection to clear metadata cache data for.',
            'short' => 'c',
            'default' => 'mongo',
        ])->addArgument('name', [
            'help' => 'A specific collection you want to clear cached data for.',
            'required' => false,
        ]);

        return $parser;
    }
}
