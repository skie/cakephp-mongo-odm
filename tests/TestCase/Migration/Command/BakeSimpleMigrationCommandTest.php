<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Cake\Console\CommandInterface;
use Crustum\Mongo\Migration\Command\BakeSimpleMigrationCommand;
use Crustum\Mongo\Test\TestCase\Command\TestCase as CommandTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `bake mongo_migration_simple` command.
 */
#[CoversClass(BakeSimpleMigrationCommand::class)]
class BakeSimpleMigrationCommandTest extends CommandTestCase
{
    /**
     * Test baking a plain migration file.
     *
     * Runs through the console integration stack (like the sibling
     * bake tests): template rendering needs the booted Bake +
     * TwigView plugin environment that direct construction bypasses.
     *
     * @return void
     */
    public function testBakesPlainMigration(): void
    {
        $this->exec($this->withMigrationSource('bake mongo_migration_simple BakeSimpleTest --connection mongo'));

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertOutputContains('Baked `BakeSimpleTest`');

        $files = glob($this->migrationDir() . '*_BakeSimpleTest.php');
        $this->assertNotEmpty($files);
        $this->generatedFiles = $files;

        $content = file_get_contents($files[0]);
        $this->assertStringContainsString('use Crustum\Mongo\Migration\BaseMigration;', $content);
        $this->assertStringContainsString('class BakeSimpleTest extends BaseMigration', $content);
        $this->assertStringContainsString('public function change(): void', $content);
    }

    /**
     * Test command naming.
     *
     * @return void
     */
    public function testNaming(): void
    {
        $command = new BakeSimpleMigrationCommand();

        $this->assertSame('bake mongo_migration_simple', BakeSimpleMigrationCommand::defaultName());
        $this->assertSame('mongo_migration_simple', $command->name());
    }
}
