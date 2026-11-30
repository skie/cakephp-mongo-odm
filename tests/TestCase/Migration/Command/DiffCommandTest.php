<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Command;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Command\DiffCommand;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the DiffCommand operation helpers.
 *
 * The console flow itself needs a lock file and a live database; the
 * drop-gate and preview logic are pure and tested directly here.
 */
#[CoversClass(DiffCommand::class)]
class DiffCommandTest extends TestCase
{
    /**
     * Test dropCollections lists dropped collections without duplicates.
     *
     * @return void
     */
    public function testDropCollections(): void
    {
        $this->assertSame([], DiffCommand::dropCollections([]));
        $this->assertSame([], DiffCommand::dropCollections([
            ['type' => 'createCollection', 'collection' => 'articles'],
            ['type' => 'dropIndex', 'collection' => 'articles', 'name' => 'email_1'],
        ]));
        $this->assertSame(
            ['legacy', 'stale'],
            DiffCommand::dropCollections([
                ['type' => 'dropCollection', 'collection' => 'legacy'],
                ['type' => 'setValidator', 'collection' => 'articles'],
                ['type' => 'dropCollection', 'collection' => 'stale'],
                ['type' => 'dropCollection', 'collection' => 'legacy'],
            ]),
        );
    }

    /**
     * Test previewLines renders one line per operation.
     *
     * @return void
     */
    public function testPreviewLines(): void
    {
        $lines = DiffCommand::previewLines([
            ['type' => 'createCollection', 'collection' => 'articles'],
            ['type' => 'dropIndex', 'collection' => 'articles', 'name' => 'email_1'],
        ]);

        $this->assertSame(
            [' - createCollection articles', ' - dropIndex articles email_1'],
            $lines,
        );
    }

    /**
     * Test buildMigrationFile bakes every operation kind into up().
     *
     * @return void
     */
    public function testBuildMigrationFile(): void
    {
        $command = new class extends DiffCommand {
            /**
             * @param string $className Migration class name
             * @param list<array<string, mixed>> $operations Diff operations
             * @return string PHP file content
             */
            public function exposedBuildMigrationFile(string $className, array $operations): string
            {
                return $this->buildMigrationFile($className, $operations);
            }
        };

        $content = $command->exposedBuildMigrationFile('SchemaSync', [
            ['type' => 'createCollection', 'collection' => 'articles', 'options' => []],
            ['type' => 'dropCollection', 'collection' => 'legacy'],
            ['type' => 'createIndex', 'collection' => 'articles', 'name' => 'email_1', 'key' => ['email' => 1], 'options' => []],
            ['type' => 'dropIndex', 'collection' => 'articles', 'name' => 'old_1'],
            ['type' => 'setValidator', 'collection' => 'articles', 'validator' => null],
        ]);

        $this->assertStringContainsString('class SchemaSync extends BaseMigration', $content);
        $this->assertStringContainsString("\$this->createCollection('articles', []);", $content);
        $this->assertStringContainsString("\$this->dropCollection('legacy');", $content);
        $this->assertStringContainsString("\$this->dropIndex('articles', 'old_1');", $content);
        $this->assertStringContainsString('public function down(): void', $content);
    }
}
