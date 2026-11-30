<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\InExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\QueryExpression;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the InExpression class.
 */
#[CoversClass(InExpression::class)]
class InExpressionTest extends TestCase
{
    /**
     * Test basic `$in` compilation.
     *
     * @return void
     */
    public function testInConditions(): void
    {
        $expression = new InExpression('status', ['a', 'b']);

        $this->assertSame(['status' => ['$in' => ['a', 'b']]], $expression->getConditions());
    }

    /**
     * Test an explicit `$nin` operator.
     *
     * @return void
     */
    public function testNotInConditions(): void
    {
        $expression = new InExpression('status', ['a', 'b'], '$nin');

        $this->assertSame(['status' => ['$nin' => ['a', 'b']]], $expression->getConditions());
    }

    /**
     * Test nested expression values are compiled via `getConditions()`.
     *
     * @return void
     */
    public function testNestedExpressionValues(): void
    {
        $nested = new ComparisonExpression('age', 18, '>');
        $expression = new InExpression('status', ['a', $nested]);

        $this->assertSame(
            ['status' => ['$in' => ['a', ['age' => ['$gt' => 18]]]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test a non-list value fails with a clear message.
     *
     * @return void
     */
    public function testNonListValueThrows(): void
    {
        $expression = new InExpression('status', new QueryExpression(['a' => 1]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/value list/');
        $expression->getConditions();
    }

    /**
     * Test traverse visits nested expression values.
     *
     * @return void
     */
    public function testTraverseWithNested(): void
    {
        $nested = new ComparisonExpression('age', 18, '>');
        $expression = new InExpression('status', ['a', $nested]);

        $visited = [];
        $result = $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertSame($expression, $result);
        $this->assertCount(2, $visited);
        $this->assertSame($expression, $visited[0]);
        $this->assertSame($nested, $visited[1]);
    }

    /**
     * Test traverse with only raw values visits just the expression.
     *
     * @return void
     */
    public function testTraverseRawOnly(): void
    {
        $expression = new InExpression('status', ['a', 'b']);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertSame($expression, $visited[0]);
    }

    /**
     * Test traverse with a non-list value visits just the expression.
     *
     * @return void
     */
    public function testTraverseNonList(): void
    {
        $expression = new InExpression('status', new QueryExpression(['a' => 1]));

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertSame($expression, $visited[0]);
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $expression = new InExpression('status', ['a']);

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new InExpression('status', ['a', 'b']);

        $this->assertSame('{"status":{"$in":["a","b"]}}', $expression->sql(new ValueBinder()));
    }
}
