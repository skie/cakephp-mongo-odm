<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ModExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the ModExpression class.
 */
#[CoversClass(ModExpression::class)]
class ModExpressionTest extends TestCase
{
    /**
     * Test the `$mod` shape.
     *
     * @return void
     */
    public function testConditions(): void
    {
        $expression = new ModExpression('age', 2, 0);

        $this->assertSame(['age' => ['$mod' => [2, 0]]], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new ModExpression('age', 4, 1);

        $this->assertSame('{"age":{"$mod":[4,1]}}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new ModExpression('age', 2, 0));
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new ModExpression('age', 2, 0);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertInstanceOf(ModExpression::class, $visited[0]);
    }
}
