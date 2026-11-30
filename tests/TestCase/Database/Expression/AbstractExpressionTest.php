<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\AbstractExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the AbstractExpression base class via a minimal subclass.
 */
#[CoversClass(AbstractExpression::class)]
class AbstractExpressionTest extends TestCase
{
    /**
     * Test the default conditions are empty.
     *
     * @return void
     */
    public function testDefaultConditions(): void
    {
        $expression = new class extends AbstractExpression {
        };

        $this->assertSame([], $expression->getConditions());
        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() encodes the default conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new class extends AbstractExpression {
        };

        $this->assertSame('[]', $expression->sql(new ValueBinder()));
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new class extends AbstractExpression {
        };

        $visited = [];
        $result = $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertSame($expression, $result);
        $this->assertCount(1, $visited);
        $this->assertSame($expression, $visited[0]);
    }
}
