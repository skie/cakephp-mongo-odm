<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\Migration\BaseSeed;
use Crustum\Mongo\Migration\Command\SeedCommand;
use Crustum\Mongo\Migration\Migration\Manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo migrations seed` command end to end.
 */
#[CoversClass(SeedCommand::class)]
#[CoversClass(Manager::class)]
#[CoversClass(BaseSeed::class)]
class SeedCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(SeedCommand::class, 'mongo migrations seed');
    }

    /**
     * Test seeding runs all seeders and records them.
     *
     * @return void
     */
    public function testSeedAll(): void
    {
        $this->exec('mongo migrations seed --connection test_mongo --source ManagerSeeds --force');

        $this->assertExitSuccess();
        $this->assertOutputContains('UserSeeder');
        $this->assertOutputContains('seeded');

        $connection = ConnectionManager::get('test_mongo');
        $this->assertSame(2, $connection->getCollection('mig_seed_users')->countDocuments());
        $this->assertSame(2, $connection->getCollection('mig_seed_posts')->countDocuments());
    }

    /**
     * Test seeding a single named seeder.
     *
     * @return void
     */
    public function testSeedSingle(): void
    {
        $this->exec('mongo migrations seed GSeeder --connection test_mongo --source ManagerSeeds --force');

        $this->assertExitSuccess();
        $this->assertOutputContains('GSeeder');

        $connection = ConnectionManager::get('test_mongo');
        $this->assertSame(1, $connection->getCollection('mig_seed_posts')->countDocuments());
        $this->assertSame(0, $connection->getCollection('mig_seed_users')->countDocuments());
    }

    /**
     * Test a fake seed run records without writing documents.
     *
     * @return void
     */
    public function testSeedFake(): void
    {
        $this->exec('mongo migrations seed GSeeder --connection test_mongo --source ManagerSeeds --fake');

        $this->assertExitSuccess();
        $this->assertOutputContains('faked');

        $connection = ConnectionManager::get('test_mongo');
        $this->assertSame(0, $connection->getCollection('mig_seed_posts')->countDocuments());
        $seeds = $connection->getCollection('_seeds')->find()->toArray();
        $this->assertCount(1, $seeds);
    }
}
