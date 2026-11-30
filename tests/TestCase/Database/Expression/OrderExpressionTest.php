<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\Expression\IdentifierExpression as CakeIdentifierExpression;
use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\OrderByExpression;
use Crustum\Mongo\Database\Expression\OrderClauseExpression;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the OrderByExpression and OrderClauseExpression classes.
 */
#[CoversClass(OrderByExpression::class)]
#[CoversClass(OrderClauseExpression::class)]
class OrderExpressionTest extends TestCase
{
    /**
     * Test string conditions with an explicit direction.
     *
     * @return void
     */
    public function testStringCondition(): void
    {
        $expression = new OrderByExpression('title DESC');

        $this->assertSame(['title' => -1], $expression->getConditions());
    }

    /**
     * Test string conditions default to ascending.
     *
     * @return void
     */
    public function testStringConditionDefaultsToAsc(): void
    {
        $expression = new OrderByExpression('title');

        $this->assertSame(['title' => 1], $expression->getConditions());
    }

    /**
     * Test map conditions with mixed direction spellings.
     *
     * @return void
     */
    public function testMapConditions(): void
    {
        $expression = new OrderByExpression(['title' => 'ASC', 'created' => 'desc', 'views' => -1]);

        $this->assertSame(['title' => 1, 'created' => -1, 'views' => -1], $expression->getConditions());
    }

    /**
     * Test list conditions default to ascending.
     *
     * @return void
     */
    public function testListConditions(): void
    {
        $expression = new OrderByExpression(['title', 'created']);

        $this->assertSame(['title' => 1, 'created' => 1], $expression->getConditions());
    }

    /**
     * Test adding clauses after construction.
     *
     * @return void
     */
    public function testAdd(): void
    {
        $expression = new OrderByExpression();
        $this->assertSame([], $expression->getConditions());

        $expression->add('title DESC')->add(['created' => 'asc']);

        $this->assertSame(['title' => -1, 'created' => 1], $expression->getConditions());
    }

    /**
     * Test adding an OrderClauseExpression instance keeps it as-is.
     *
     * @return void
     */
    public function testAddClauseInstance(): void
    {
        $clause = new OrderClauseExpression('title', 'DESC');
        $expression = new OrderByExpression($clause);

        $this->assertSame([$clause], $expression->getClauses());
        $this->assertSame(['title' => -1], $expression->getConditions());
    }

    /**
     * Test OrderClauseExpression directions.
     *
     * @return void
     */
    public function testClauseDirections(): void
    {
        $this->assertSame(['title' => 1], (new OrderClauseExpression('title', 'asc'))->getConditions());
        $this->assertSame(['title' => -1], (new OrderClauseExpression('title', 'DESC'))->getConditions());
        $this->assertSame(['title' => 1], (new OrderClauseExpression('title', 1))->getConditions());
        $this->assertSame(['title' => -1], (new OrderClauseExpression('title', -1))->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded sort document.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new OrderByExpression(['title' => 'DESC']);

        $this->assertSame('{"title":-1}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expressions implement the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new OrderByExpression());
        $this->assertInstanceOf(MongoExpressionInterface::class, new OrderClauseExpression('title', 'asc'));
    }

    /**
     * Test traverse visits the expression and its clauses.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new OrderByExpression(['title' => 'DESC', 'created' => 'asc']);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(3, $visited);
        $this->assertInstanceOf(OrderByExpression::class, $visited[0]);
        $this->assertContainsOnlyInstancesOf(OrderClauseExpression::class, [$visited[1], $visited[2]]);
    }

    /**
     * Test cloning a clause with a plain field keeps the conditions.
     *
     * @return void
     */
    public function testClauseClonePlainField(): void
    {
        $clause = new OrderClauseExpression('title', 'DESC');
        $clone = clone $clause;

        $this->assertSame(['title' => -1], $clone->getConditions());
        $this->assertSame('{"title":-1}', $clone->sql(new ValueBinder()));
    }

    /**
     * Test adding a Cake expression object wraps it in a clause.
     *
     * @return void
     */
    public function testAddExpressionObject(): void
    {
        $inner = new ComparisonExpression('age', 18, '>');
        $expression = new OrderByExpression();
        $expression->add($inner);

        $clauses = $expression->getClauses();
        $this->assertCount(1, $clauses);
        $this->assertSame(['{"age":{"$gt":18}}' => 1], $expression->getConditions());
    }

    /**
     * Test a map value holding a clause instance is kept as-is.
     *
     * @return void
     */
    public function testMapWithClauseValue(): void
    {
        $clause = new OrderClauseExpression('title', 'DESC');
        $expression = new OrderByExpression(['title' => $clause]);

        $this->assertSame([$clause], $expression->getClauses());
        $this->assertSame(['title' => -1], $expression->getConditions());
    }

    /**
     * Test a clause on a Mongo expression field uses its JSON shape.
     *
     * @return void
     */
    public function testClauseMongoField(): void
    {
        $field = new ComparisonExpression('age', 18, '>');
        $clause = new OrderClauseExpression($field, 'asc');

        $this->assertSame(['{"age":{"$gt":18}}' => 1], $clause->getConditions());
    }

    /**
     * Test a clause on a Cake expression field uses its SQL string.
     *
     * @return void
     */
    public function testClauseCakeField(): void
    {
        $field = new CakeIdentifierExpression('title');
        $clause = new OrderClauseExpression($field, 'desc');

        $this->assertSame(
            [$field->sql(new ValueBinder()) => -1],
            $clause->getConditions(),
        );
    }

    /**
     * Test traversing a clause with a plain field visits only the clause.
     *
     * @return void
     */
    public function testClauseTraversePlainField(): void
    {
        $clause = new OrderClauseExpression('title', 'asc');

        $visited = [];
        $result = $clause->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertSame($clause, $result);
        $this->assertCount(1, $visited);
        $this->assertSame($clause, $visited[0]);
    }

    /**
     * Test cloning a clause deep-clones an expression field.
     *
     * @return void
     */
    public function testClauseCloneDeepClonesField(): void
    {
        $clause = new OrderClauseExpression(new ComparisonExpression('age', 18, '>'), 'DESC');
        $clone = clone $clause;

        $this->assertSame($clause->getConditions(), $clone->getConditions());

        $nodes = [];
        $clause->traverse(function ($node) use (&$nodes): void {
            $nodes[] = $node;
        });
        $cloneNodes = [];
        $clone->traverse(function ($node) use (&$cloneNodes): void {
            $cloneNodes[] = $node;
        });

        $this->assertCount(2, $nodes);
        $this->assertCount(2, $cloneNodes);
        $this->assertNotSame($nodes[1], $cloneNodes[1]);
    }
}
