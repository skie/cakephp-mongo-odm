<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the IdentifierExpression class.
 */
#[CoversClass(IdentifierExpression::class)]
class IdentifierExpressionTest extends TestCase
{
    /**
     * Test the identifier is stored and returned.
     *
     * @return void
     */
    public function testGetIdentifier(): void
    {
        $expression = new IdentifierExpression('author_id');

        $this->assertSame('author_id', $expression->getIdentifier());
    }

    /**
     * Test the Mongo field reference shape.
     *
     * @return void
     */
    public function testGetConditions(): void
    {
        $expression = new IdentifierExpression('author_id');

        $this->assertSame(['$field' => 'author_id'], $expression->getConditions());
    }

    /**
     * Test compile() matches `getConditions()`.
     *
     * @return void
     */
    public function testCompile(): void
    {
        $expression = new IdentifierExpression('author_id');

        $this->assertSame($expression->getConditions(), $expression->compile());
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new IdentifierExpression('author_id');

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
        $expression = new IdentifierExpression('author_id');

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new IdentifierExpression('author_id');

        $this->assertSame('{"$field":"author_id"}', $expression->sql(new ValueBinder()));
    }
}
