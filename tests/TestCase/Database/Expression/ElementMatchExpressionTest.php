<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\ElementMatchExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the ElementMatchExpression class.
 */
#[CoversClass(ElementMatchExpression::class)]
class ElementMatchExpressionTest extends TestCase
{
    /**
     * Test simple conditions compile to `$elemMatch`.
     *
     * @return void
     */
    public function testConditions(): void
    {
        $expression = new ElementMatchExpression('scores', ['score' => 5, 'qty' => 2]);

        $this->assertSame(
            ['scores' => ['$elemMatch' => ['score' => 5, 'qty' => 2]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test a list of single-key maps is flattened before compiling.
     *
     * @return void
     */
    public function testListConditionsAreFlattened(): void
    {
        $expression = new ElementMatchExpression('scores', [['score' => 5], ['qty' => 2]]);

        $this->assertSame(
            ['scores' => ['$elemMatch' => ['score' => 5, 'qty' => 2]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test nested expression values are compiled via `getConditions()`.
     *
     * @return void
     */
    public function testNestedExpressionValue(): void
    {
        $nested = new ComparisonExpression('score', 5, '>');
        $expression = new ElementMatchExpression('scores', ['score' => $nested]);

        $this->assertSame(
            ['scores' => ['$elemMatch' => ['score' => ['score' => ['$gt' => 5]]]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test traverse visits nested expressions and raw values.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $nested = new ComparisonExpression('score', 5, '>');
        $expression = new ElementMatchExpression('scores', ['score' => $nested, 'qty' => 2]);

        $visited = [];
        $result = $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertSame($expression, $result);
        $this->assertCount(3, $visited);
        $this->assertSame($expression, $visited[0]);
        $this->assertSame($nested, $visited[1]);
        $this->assertSame(2, $visited[2]);
    }

    /**
     * Test traverse with only raw values visits each value.
     *
     * @return void
     */
    public function testTraverseRawOnly(): void
    {
        $expression = new ElementMatchExpression('scores', ['score' => 5]);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(2, $visited);
        $this->assertSame($expression, $visited[0]);
        $this->assertSame(5, $visited[1]);
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $expression = new ElementMatchExpression('scores', ['score' => 5]);

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new ElementMatchExpression('scores', ['score' => 5]);

        $this->assertSame(
            '{"scores":{"$elemMatch":{"score":5}}}',
            $expression->sql(new ValueBinder()),
        );
    }
}
