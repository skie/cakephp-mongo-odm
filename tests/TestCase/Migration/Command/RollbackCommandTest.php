<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Migration\Command\RollbackCommand;
use Crustum\Mongo\Migration\Migration\Manager;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo migrations rollback` command end to end.
 */
#[CoversClass(RollbackCommand::class)]
#[CoversClass(Manager::class)]
#[CoversClass(BaseMigration::class)]
class RollbackCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(RollbackCommand::class, 'mongo migrations rollback');
    }

    /**
     * Test rolling back the last migration.
     *
     * @return void
     */
    public function testRollbackLast(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $this->exec('mongo migrations rollback --connection test_mongo --source ManagerMigrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('All Done');
        $this->assertSame([20260811000000], $this->journalVersions());
    }

    /**
     * Test rolling back by count reverts everything.
     *
     * @return void
     */
    public function testRollbackCount(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $this->exec('mongo migrations rollback --connection test_mongo --source ManagerMigrations --count 2 --force');

        $this->assertExitSuccess();
        $this->assertSame([], $this->journalVersions());
        $this->assertNotContains('mig_products', $this->connection()->getSchemaCollection()->listCollections());
    }

    /**
     * Test a fake rollback marks versions down without executing them.
     *
     * @return void
     */
    public function testRollbackFake(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $this->exec('mongo migrations rollback --connection test_mongo --source ManagerMigrations --fake');

        $this->assertExitSuccess();
        $this->assertSame([20260811000000], $this->journalVersions());
        $this->assertContains('mig_products', $this->connection()->getSchemaCollection()->listCollections());
    }

    /**
     * Test count and date options are mutually exclusive.
     *
     * @return void
     */
    public function testRollbackCountAndDateMutuallyExclusive(): void
    {
        $this->expectException(LogicException::class);

        $this->exec('mongo migrations rollback --connection test_mongo --source ManagerMigrations --count 2 --date 2026-08-11');
    }
}
