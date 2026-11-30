<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Migration\Command\MigrateCommand;
use Crustum\Mongo\Migration\Migration\Manager;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo migrations migrate` command end to end.
 *
 * Uses the shared `ManagerMigrations` fixtures read-only; the journal and
 * `mig_products` are cleaned around each test.
 */
#[CoversClass(MigrateCommand::class)]
#[CoversClass(Manager::class)]
#[CoversClass(BaseMigration::class)]
class MigrateCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(MigrateCommand::class, 'mongo migrations migrate');
    }

    /**
     * Test that the help lists the migrate options.
     *
     * @return void
     */
    public function testHelp(): void
    {
        $this->exec('mongo migrations migrate --help');

        $this->assertExitSuccess();
        $this->assertOutputContains('Apply migrations to a Mongo datasource');
        $this->assertOutputContains('--target');
    }

    /**
     * Test migrating with an empty source succeeds without changes.
     *
     * @return void
     */
    public function testMigrateEmptySource(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source Nomigrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('All Done');
        $this->assertSame([], $this->journalVersions());
    }

    /**
     * Test migrating applies all fixture migrations and records the journal.
     *
     * @return void
     */
    public function testMigrateAppliesFixtures(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('All Done');
        $this->assertSame([20260811000000, 20260812000000], $this->journalVersions());
        $this->assertContains('mig_products', $this->connection()->getSchemaCollection()->listCollections());
    }

    /**
     * Test migrating up to a target version applies only older migrations.
     *
     * @return void
     */
    public function testMigrateTarget(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations --target 20260811000000');

        $this->assertExitSuccess();
        $this->assertSame([20260811000000], $this->journalVersions());
    }

    /**
     * Test a fake migration marks versions without executing them.
     *
     * @return void
     */
    public function testMigrateFake(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations --fake');

        $this->assertExitSuccess();
        $this->assertSame([20260811000000, 20260812000000], $this->journalVersions());
        $this->assertNotContains('mig_products', $this->connection()->getSchemaCollection()->listCollections());
    }

    /**
     * Test count and date options are mutually exclusive.
     *
     * @return void
     */
    public function testMigrateCountAndDateMutuallyExclusive(): void
    {
        $this->expectException(LogicException::class);

        $this->exec('mongo migrations migrate --connection test_mongo --source ManagerMigrations --count 2 --date 2026-08-11');
    }

    /**
     * Test version and date options are mutually exclusive.
     *
     * @return void
     */
    public function testMigrateVersionAndDateMutuallyExclusive(): void
    {
        $this->expectException(LogicException::class);

        $this->exec('mongo migrations migrate --connection test_mongo --source ManagerMigrations --target 20260811000000 --date 2026-08-11');
    }
}
