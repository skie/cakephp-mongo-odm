<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Test\TestCase\Command\TestCase as BakeTestCase;

/**
 * Base test case for the `mongo migrations` console commands.
 *
 * Reuses the bake test application (it loads Crustum/Mongo, so both `bake`
 * and `mongo` commands resolve) with an isolated migration source folder.
 * The shared `test_mongo` journal and the `mig_products` fixture collection
 * are cleaned before and after each test so console runs never leak state.
 */
abstract class MigrationCommandTestCase extends BakeTestCase
{
    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanMigrationState();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->cleanMigrationState();
        parent::tearDown();
    }

    /**
     * Drops fixture collections and clears the migration journal and seed log.
     *
     * @return void
     */
    protected function cleanMigrationState(): void
    {
        $connection = $this->connection();
        $connection->getDatabase()->dropCollection('mig_products');
        $connection->getDatabase()->dropCollection('mig_seed_users');
        $connection->getDatabase()->dropCollection('mig_seed_posts');
        $connection->getDatabase()->dropCollection('mig_seed_products');

        $connection->getCollection('cake_migrations')->deleteMany([]);
        $connection->getCollection('_seeds')->deleteMany([]);
    }

    /**
     * Writes a migration fixture with a unique class name.
     *
     * Fixtures declare global classes, so sharing one file path between
     * tests is safe (`require_once`), but copying the same class to a
     * second scanned folder fatals the process — hence unique names here.
     *
     * @param string $className Migration class name (must be globally unique)
     * @param int $version Migration version
     * @param string $body Migration method bodies
     * @return void
     */
    protected function writeMigration(string $className, int $version, string $body): void
    {
        $content = <<<PHP
        <?php
        declare(strict_types=1);

        use Crustum\Mongo\Migration\BaseMigration;

        class {$className} extends BaseMigration
        {
        {$body}
        }

        PHP;

        file_put_contents($this->migrationDir() . $version . '_' . $className . '.php', $content);
    }

    /**
     * Returns the test_mongo connection.
     *
     * @return \Crustum\Mongo\Database\Connection
     */
    protected function connection(): Connection
    {
        $connection = ConnectionManager::get('test_mongo');
        assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Returns the applied migration versions from the journal.
     *
     * @return list<int>
     */
    protected function journalVersions(): array
    {
        $versions = [];
        $entries = ConnectionManager::get('test_mongo')
            ->getCollection('cake_migrations')
            ->find([], ['sort' => ['version' => 1]]);
        foreach ($entries as $entry) {
            $versions[] = (int)$entry['version'];
        }

        return $versions;
    }

    /**
     * Asserts a command name stays stable (commands are referenced by name).
     *
     * @param class-string<\Cake\Command\Command> $command Command class
     * @param string $expected Expected default name
     * @return void
     */
    protected function assertCommandName(string $command, string $expected): void
    {
        $this->assertSame($expected, $command::defaultName());
        $this->assertNotEmpty($command::getDescription());
    }
}
