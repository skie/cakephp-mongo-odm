<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\ViewDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\ViewDefinition value object.
 */
#[CoversClass(ViewDefinition::class)]
class ViewDefinitionTest extends TestCase
{
    /**
     * Test the definition keeps view name, source, pipeline, and options.
     *
     * @return void
     */
    public function testKeepsDefinition(): void
    {
        $pipeline = [['$match' => ['published' => true]]];
        $definition = new ViewDefinition('published_articles', 'articles', $pipeline, ['collation' => ['locale' => 'en']]);

        $this->assertSame('published_articles', $definition->viewName);
        $this->assertSame('articles', $definition->viewOn);
        $this->assertSame($pipeline, $definition->pipeline);
        $this->assertSame(['collation' => ['locale' => 'en']], $definition->options);
    }

    /**
     * Test empty view name throws.
     *
     * @return void
     */
    public function testRejectsEmptyViewName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ViewDefinition('', 'articles', []);
    }

    /**
     * Test empty source collection name throws.
     *
     * @return void
     */
    public function testRejectsEmptyViewOn(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ViewDefinition('published_articles', '', []);
    }
}
