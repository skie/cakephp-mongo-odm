<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ArrayExpression;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the ArrayExpression class.
 */
#[CoversClass(ArrayExpression::class)]
class ArrayExpressionTest extends TestCase
{
    /**
     * Test scalar conditions compile to an operator list.
     *
     * @return void
     */
    public function testScalarConditions(): void
    {
        $expression = new ArrayExpression('tags', ['cake', 'mongo'], '$all');

        $this->assertSame(['tags' => ['$all' => ['cake', 'mongo']]], $expression->getConditions());
    }

    /**
     * Test nested expressions are compiled before wrapping.
     *
     * @return void
     */
    public function testNestedExpressions(): void
    {
        $expression = new ArrayExpression(
            'age',
            [new ComparisonExpression('age', 18, '>')],
            '$in',
        );

        $this->assertSame(['age' => ['$in' => [['age' => ['$gt' => 18]]]]], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new ArrayExpression('tags', ['cake'], '$all');

        $this->assertSame('{"tags":{"$all":["cake"]}}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new ArrayExpression('tags', [], '$all'));
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new ArrayExpression('tags', ['cake'], '$all');

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertInstanceOf(ArrayExpression::class, $visited[0]);
    }
}
