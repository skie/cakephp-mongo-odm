<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Command;

use Cake\Console\BaseCommand;
use Crustum\Mongo\Migration\Command\BakeMigrationDiffCommand;
use RuntimeException;

/**
 * BakeMigrationDiffCommandTest class
 *
 * Port of `Migrations\Test\TestCase\Command\BakeMigrationDiffCommandTest` for
 * the Mongo diff bake command (`bake mongo_migration_diff`, a thin alias over
 * `mongo migrations diff`). The lock file and baked migrations live in
 * `CONFIG/MongoMigrations/` (throwaway test app config) and are cleaned up.
 * SQL-specific scenarios (comparison DBs, unified tables, per-dialect diffs)
 * have no Mongo analog and are skipped.
 */
class BakeMigrationDiffCommandTest extends TestCase
{
    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        mongoTestCleanMigrationDir($this->migrationDir());
        parent::tearDown();
    }

    /**
     * Test the command name stays stable.
     *
     * @return void
     */
    public function testDefaultName(): void
    {
        $this->assertSame('bake mongo_migration_diff', BakeMigrationDiffCommand::defaultName());
    }

    /**
     * Test that a diff against a matching lock file reports no differences.
     *
     * The lock is produced by `mongo schema dump` so it exactly matches the
     * live schema.
     *
     * @return void
     */
    public function testNoDifferences(): void
    {
        $this->exec($this->withMigrationSource('mongo schema dump --connection mongo'));
        $this->assertExitCode(BaseCommand::CODE_SUCCESS);

        $this->exec($this->withMigrationSource('bake mongo_migration_diff BakeSchemaSync --connection mongo'));

        $this->assertExitCode(BaseCommand::CODE_SUCCESS);
        $this->assertOutputContains('No schema differences found.');
    }

    /**
     * Test that a diff without a lock file throws.
     *
     * @return void
     */
    public function testMissingDump(): void
    {
        $lock = $this->migrationDir() . 'schema-dump-mongo.lock';
        if (file_exists($lock)) {
            unlink($lock);
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not exist. Run `mongo schema dump` first.');
        $this->exec($this->withMigrationSource('bake mongo_migration_diff BakeSchemaSync --connection mongo'));
    }

    /**
     * Test that a diff with a stale lock file (empty desired schema) bakes a
     * migration dropping the collections that exist live but are not desired.
     *
     * Baking drops requires explicit `--allow-drops` consent.
     *
     * @return void
     */
    public function testDiffBakesMigration(): void
    {
        // Empty desired schema (nothing yet migrated).
        file_put_contents(
            $this->migrationDir() . 'schema-dump-mongo.lock',
            serialize([]),
        );

        $this->exec($this->withMigrationSource('bake mongo_migration_diff BakeSchemaSync --connection mongo --allow-drops'));

        $this->assertExitCode(BaseCommand::CODE_SUCCESS);
        $files = glob($this->migrationDir() . '*_BakeSchemaSync.php');
        $this->assertNotEmpty($files);
        $result = file_get_contents($files[0]);

        $this->assertStringContainsString('class BakeSchemaSync extends BaseMigration', $result);
        $this->assertStringContainsString('dropCollection', $result);
    }

    /**
     * Test that a drop-heavy diff without consent is refused.
     *
     * @return void
     */
    public function testDiffDropsWithoutConsentAreRefused(): void
    {
        file_put_contents(
            $this->migrationDir() . 'schema-dump-mongo.lock',
            serialize([]),
        );

        $this->exec($this->withMigrationSource('bake mongo_migration_diff BakeSchemaSync --connection mongo'));

        $this->assertExitCode(BaseCommand::CODE_ERROR);
        $this->assertErrorContains('--allow-drops');
        $files = glob($this->migrationDir() . '*_BakeSchemaSync.php');
        $this->assertSame([], $files);
    }

    /**
     * Test that --dry-run previews the diff without baking.
     *
     * @return void
     */
    public function testDiffDryRunPreviewsWithoutBaking(): void
    {
        file_put_contents(
            $this->migrationDir() . 'schema-dump-mongo.lock',
            serialize([]),
        );

        $this->exec($this->withMigrationSource('bake mongo_migration_diff BakeSchemaSync --connection mongo --dry-run'));

        $this->assertExitCode(BaseCommand::CODE_SUCCESS);
        $this->assertOutputContains('DRY RUN');
        $files = glob($this->migrationDir() . '*_BakeSchemaSync.php');
        $this->assertSame([], $files);
    }
}
