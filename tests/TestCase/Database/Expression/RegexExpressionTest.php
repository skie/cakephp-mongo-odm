<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\RegexExpression;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the RegexExpression class.
 */
#[CoversClass(RegexExpression::class)]
class RegexExpressionTest extends TestCase
{
    /**
     * Test a pattern without options omits `$options`.
     *
     * @return void
     */
    public function testConditionsWithoutOptions(): void
    {
        $expression = new RegexExpression('name', '^j');

        $this->assertSame(['name' => ['$regex' => '^j']], $expression->getConditions());
    }

    /**
     * Test a pattern with options includes `$options`.
     *
     * @return void
     */
    public function testConditionsWithOptions(): void
    {
        $expression = new RegexExpression('name', '^j', 'i');

        $this->assertSame(
            ['name' => ['$regex' => '^j', '$options' => 'i']],
            $expression->getConditions(),
        );
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new RegexExpression('name', '^j');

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
        $expression = new RegexExpression('name', '^j');

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new RegexExpression('name', '^j', 'i');

        $this->assertSame(
            '{"name":{"$regex":"^j","$options":"i"}}',
            $expression->sql(new ValueBinder()),
        );
    }
}
