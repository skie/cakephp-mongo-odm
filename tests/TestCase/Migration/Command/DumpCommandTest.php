<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Crustum\Mongo\Migration\Command\DumpCommand;
use Crustum\Mongo\Migration\Migration\SchemaDumper;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `mongo schema dump` command end to end.
 */
#[CoversClass(DumpCommand::class)]
#[CoversClass(SchemaDumper::class)]
class DumpCommandTest extends MigrationCommandTestCase
{
    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertCommandName(DumpCommand::class, 'mongo schema dump');
    }

    /**
     * Test dumping the schema writes the lock file.
     *
     * @return void
     */
    public function testDumpWritesLockFile(): void
    {
        $this->exec('mongo migrations migrate --connection test_mongo --no-lock --source ManagerMigrations');
        $this->assertExitSuccess();

        $lock = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crustum-dump-test-' . uniqid() . '.lock';
        try {
            $this->exec('mongo schema dump --connection test_mongo --path ' . $lock);

            $this->assertExitSuccess();
            $this->assertFileExists($lock);
            $this->assertOutputContains('Dumped schema');

            $schema = unserialize((string)file_get_contents($lock), ['allowed_classes' => true]);
            $this->assertIsArray($schema);
            $this->assertArrayHasKey('mig_products', $schema);
        } finally {
            if (file_exists($lock)) {
                unlink($lock);
            }
        }
    }

    /**
     * Test dumping with an invalid connection fails loudly.
     *
     * @return void
     */
    public function testDumpInvalidConnection(): void
    {
        $this->expectExceptionMessage('is not a Crustum\Mongo\Database\Connection instance');

        $this->exec('mongo schema dump --connection test --path ' . sys_get_temp_dir() . '/x.lock');
    }
}
