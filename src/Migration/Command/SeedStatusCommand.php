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
use Crustum\Mongo\Migration\Config\ConfigInterface;
use Crustum\Mongo\Migration\Migration\ManagerFactory;
use Crustum\Mongo\Migration\Util\Util;
use Override;

/**
 * Seed status command shows which seeds have been executed.
 *
 * @ported-from \Migrations\Command\SeedStatusCommand
 */
class SeedStatusCommand extends Command
{
    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Show seed execution status.';
    }

    /**
     * The default name added to the application command list.
     *
     * @return string
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'mongo migrations seed_status';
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
            'The <info>status</info> command prints a list of all seeds, along with their execution status',
            '',
            '<info>mongo migrations seed_status</info>',
            '<info>mongo migrations seed_status --plugin Demo</info>',
            '<info>mongo migrations seed_status -f json</info>',
        ])->addOption('plugin', [
            'short' => 'p',
            'help' => 'The plugin to check seed status for',
        ])->addOption('connection', [
            'short' => 'c',
            'help' => 'The datasource connection to use',
            'default' => 'mongo',
        ])->addOption('source', [
            'short' => 's',
            'help' => 'The folder under config that seeds are in',
            'default' => ConfigInterface::DEFAULT_SEED_FOLDER,
        ])->addOption('format', [
            'short' => 'f',
            'help' => 'The output format: text or json. Defaults to text.',
            'choices' => ['text', 'json'],
            'default' => 'text',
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
        $factory = new ManagerFactory([
            'plugin' => $this->args->getOption('plugin'),
            'source' => $this->args->getOption('source'),
            'connection' => $this->args->getOption('connection'),
        ]);
        $manager = $factory->createManager($this->io);
        $config = $manager->getConfig();
        $this->io->verbose('<info>using connection</info> ' . $this->args->getOption('connection'));
        $this->io->verbose('<info>using paths</info> ' . $config->getSeedPath());
        $seeds = $manager->getSeeds();
        $adapter = $manager->getEnvironment()->getAdapter();
        $seedLog = $adapter->getSeedLog();
        $statuses = [];
        foreach ($seeds as $seed) {
            $plugin = Util::getSeedPlugin($seed);
            $seedName = $seed->getName();
            $executed = false;
            $executedAt = null;

            foreach ($seedLog as $entry) {
                if ($entry['seed_name'] === $seedName && Util::matchesSeedPlugin($entry['plugin'] ?? null, $plugin)) {
                    $executed = true;
                    $executedAt = $entry['executed_at'];
                    break;
                }
            }

            $displayName = Util::getSeedDisplayName($seedName) . ' seed';

            $statuses[] = [
                'seedName' => $displayName,
                'plugin' => $plugin,
                'status' => $executed ? 'executed' : 'pending',
                'executedAt' => $executedAt,
                'idempotent' => $seed->isIdempotent(),
            ];
        }
        $format = (string)$this->args->getOption('format');
        if ($format === 'json') {
            $json = json_encode($statuses, JSON_PRETTY_PRINT);
            if ($json !== false) {
                $this->io->out($json);
            }

            return self::CODE_SUCCESS;
        }
        if ($statuses === []) {
            $this->io->warning('No seeds found.');

            return self::CODE_SUCCESS;
        }
        $this->io->out('');
        $this->io->out('<info>Current seed execution status:</info>');
        $this->io->out('');
        $maxNameLength = max(array_map(fn(array $s): int => strlen($s['seedName']), $statuses));
        $maxPluginLength = max(array_map(fn(array $s): int => strlen($s['plugin'] ?? ''), $statuses));
        foreach ($statuses as $status) {
            $seedName = str_pad($status['seedName'], $maxNameLength);
            $plugin = $status['plugin'] ? str_pad($status['plugin'], $maxPluginLength) : str_repeat(' ', $maxPluginLength);
            $idempotent = $status['idempotent'] ? ' <info>(idempotent)</info>' : '';

            if ($status['status'] === 'executed') {
                $statusText = '<info>executed</info>';
                $date = $status['executedAt'] ? ' (' . $status['executedAt'] . ')' : '';
                $this->io->out(sprintf('  %s %s  %s%s%s', $statusText, $plugin, $seedName, $date, $idempotent));
            } else {
                $statusText = '<comment>pending</comment> ';
                $this->io->out(sprintf('  %s %s  %s%s', $statusText, $plugin, $seedName, $idempotent));
            }
        }
        $this->io->out('');
        return self::CODE_SUCCESS;
    }
}
