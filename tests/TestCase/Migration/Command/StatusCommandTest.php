<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Crustum\Mongo\Migration\Command\StatusCommand;
use Crustum\Mongo\Migration\Migration\Manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo migrations status` command end to end.
 */
#[CoversClass(StatusCommand::class)]
#[CoversClass(Manager::class)]
class StatusCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(StatusCommand::class, 'mongo migrations status');
    }

    /**
     * Test text status lists down migrations.
     *
     * @return void
     */
    public function testStatusText(): void
    {
        $this->exec('mongo migrations status --connection test_mongo --source ManagerMigrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('Migrations status:');
        $this->assertOutputContains('down');
    }

    /**
     * Test json status reports applied migrations as up.
     *
     * @return void
     */
    public function testStatusJson(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $this->exec('mongo migrations status --connection test_mongo --source ManagerMigrations --format json');

        $this->assertExitSuccess();
        $output = implode("\n", $this->_out->messages());
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertSame(['up', 'up'], array_column($decoded, 'status'));
    }

    /**
     * Test --cleanup purges journal rows for deleted migration files.
     *
     * Uses uniquely named fixtures so the shared fixture folders stay
     * untouched: global migration classes must never be declared twice
     * in one process.
     *
     * @return void
     */
    public function testCleanup(): void
    {
        $this->writeMigration(
            'StatusCleanupOne',
            20260813120000,
            <<<'PHP'
                public function up(): void
                {
                    $this->collection('mig_status_cleanup')->create();
                }

                public function down(): void
                {
                    $this->collection('mig_status_cleanup')->drop()->create();
                }
            PHP,
        );
        $this->writeMigration(
            'StatusCleanupTwo',
            20260813120001,
            <<<'PHP'
                public function up(): void
                {
                    $this->collection('mig_status_cleanup')->addField('name', 'string')->update();
                }

                public function down(): void
                {
                }
            PHP,
        );

        try {
            $this->exec($this->withMigrationSource('mongo migrations migrate --connection test_mongo --no-lock'));
            $this->assertExitSuccess();
            $this->assertSame([20260813120000, 20260813120001], $this->journalVersions());

            unlink($this->migrationDir() . '20260813120001_StatusCleanupTwo.php');

            $this->exec($this->withMigrationSource('mongo migrations status --connection test_mongo --cleanup'));

            $this->assertExitSuccess();
            $this->assertOutputContains('Removed 1 missing migration');
            $this->assertSame([20260813120000], $this->journalVersions());
        } finally {
            $this->connection()->getDatabase()->dropCollection('mig_status_cleanup');
        }
    }

    /**
     * Test --cleanup reports when there is nothing to clean.
     *
     * @return void
     */
    public function testCleanupNothingToDo(): void
    {
        $this->exec($this->withMigrationSource('mongo migrations status --connection test_mongo --cleanup'));

        $this->assertExitSuccess();
        $this->assertOutputContains('No missing migrations to clean up.');
    }
}
