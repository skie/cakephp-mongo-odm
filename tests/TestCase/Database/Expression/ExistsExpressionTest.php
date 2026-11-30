<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ExistsExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the ExistsExpression class.
 */
#[CoversClass(ExistsExpression::class)]
class ExistsExpressionTest extends TestCase
{
    /**
     * Test the default flag compiles to `$exists: true`.
     *
     * @return void
     */
    public function testExistsByDefault(): void
    {
        $expression = new ExistsExpression('deleted');

        $this->assertSame(['deleted' => ['$exists' => true]], $expression->getConditions());
    }

    /**
     * Test an explicit false flag compiles to `$exists: false`.
     *
     * @return void
     */
    public function testNotExists(): void
    {
        $expression = new ExistsExpression('deleted', false);

        $this->assertSame(['deleted' => ['$exists' => false]], $expression->getConditions());
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new ExistsExpression('deleted');

        $visited = [];
        $result = $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertSame($expression, $result);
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
        $expression = new ExistsExpression('deleted');

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new ExistsExpression('deleted', false);

        $this->assertSame('{"deleted":{"$exists":false}}', $expression->sql(new ValueBinder()));
    }
}
