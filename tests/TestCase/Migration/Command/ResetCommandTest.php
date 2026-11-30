<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Migration\Command\ResetCommand;
use Crustum\Mongo\Migration\Migration\Manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo migrations reset` command end to end.
 */
#[CoversClass(ResetCommand::class)]
#[CoversClass(Manager::class)]
#[CoversClass(BaseMigration::class)]
class ResetCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(ResetCommand::class, 'mongo migrations reset');
    }

    /**
     * Test reset rolls everything back and migrates again.
     *
     * @return void
     */
    public function testReset(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $this->exec('mongo migrations reset --connection test_mongo --source ManagerMigrations');

        $this->assertExitSuccess();
        $this->assertOutputContains('Rolling back all migrations');
        $this->assertOutputContains('Migrating to latest');
        $this->assertSame([20260811000000, 20260812000000], $this->journalVersions());
    }
}
