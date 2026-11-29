<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Ignis\Mcp;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crustum\Mcp\Server\Tool;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseQuery;
use Crustum\Mongo\Ignis\Mcp\Tools\MongoDatabaseSchema;
use Crustum\Mongo\MongoPlugin;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Ignis tool registration of the Mongo plugin.
 */
#[CoversClass(MongoPlugin::class)]
class McpToolRegistrationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(Tool::class)) {
            self::markTestSkipped('crustum/mcp not installed');
        }
    }

    /**
     * Original include config, restored after each test.
     *
     * @var mixed
     */
    private mixed $originalInclude = null;

    /**
     * Remember the original include config.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalInclude = Configure::read('Ignis.mcp.tools.include');
    }

    /**
     * Restore the original include config.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if ($this->originalInclude === null) {
            Configure::delete('Ignis.mcp.tools.include');
        } else {
            Configure::write('Ignis.mcp.tools.include', $this->originalInclude);
        }

        parent::tearDown();
    }

    /**
     * Both Mongo tools are registered from an empty config.
     *
     * @return void
     */
    public function testRegistersBothTools(): void
    {
        Configure::delete('Ignis.mcp.tools.include');

        MongoPlugin::registerMcpTools();

        $this->assertSame(
            [MongoDatabaseSchema::class, MongoDatabaseQuery::class],
            Configure::read('Ignis.mcp.tools.include'),
        );
    }

    /**
     * Existing includes (e.g. a Panifex tool set) are kept.
     *
     * @return void
     */
    public function testMergesWithoutOverwriting(): void
    {
        Configure::write('Ignis.mcp.tools.include', ['Some\\Other\\Tool']);

        MongoPlugin::registerMcpTools();

        $this->assertSame(
            ['Some\\Other\\Tool', MongoDatabaseSchema::class, MongoDatabaseQuery::class],
            Configure::read('Ignis.mcp.tools.include'),
        );
    }

    /**
     * Registration is idempotent.
     *
     * @return void
     */
    public function testIsIdempotent(): void
    {
        Configure::delete('Ignis.mcp.tools.include');

        MongoPlugin::registerMcpTools();
        MongoPlugin::registerMcpTools();

        $included = Configure::read('Ignis.mcp.tools.include');
        $this->assertIsArray($included);
        $this->assertSame(1, count(array_keys($included, MongoDatabaseSchema::class, true)));
        $this->assertSame(1, count(array_keys($included, MongoDatabaseQuery::class, true)));
    }

    /**
     * A non-array config is replaced instead of crashing.
     *
     * @return void
     */
    public function testRecoversFromNonArrayConfig(): void
    {
        Configure::write('Ignis.mcp.tools.include', 'nope');

        MongoPlugin::registerMcpTools();

        $this->assertSame(
            [MongoDatabaseSchema::class, MongoDatabaseQuery::class],
            Configure::read('Ignis.mcp.tools.include'),
        );
    }
}
