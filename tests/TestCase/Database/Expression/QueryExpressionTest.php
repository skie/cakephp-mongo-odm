<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\OuterRef;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\inOrNull;
use function Crustum\Mongo\Database\Expression\outerRef;

/**
 * Tests the QueryExpression class.
 *
 * Adapted from cake50/tests/TestCase/Database/Expression/QueryExpressionTest.php
 * for the Mongo conjunction semantics (`$and` / `$or`).
 *
 * @inspired-by \Cake\Test\TestCase\Database\Expression\QueryExpressionTest
 */
#[CoversClass(QueryExpression::class)]
class QueryExpressionTest extends TestCase
{
    /**
     * Test the default conjunction is `$and`.
     *
     * @return void
     */
    public function testDefaultConjunction(): void
    {
        $expression = new QueryExpression();
        $this->assertSame('$and', $expression->getConjunction());
        $this->assertSame([], $expression->getConditions());
    }

    /**
     * Test getConditions with a single condition.
     *
     * @return void
     */
    public function testSingleCondition(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);

        $this->assertEquals(['author_id' => 1], $expression->getConditions());
    }

    /**
     * Test getConditions with multiple conditions flatten into one array.
     *
     * @return void
     */
    public function testMultipleConditions(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);
        $expression->add(['published' => true]);

        $this->assertEquals([
            'author_id' => 1,
            'published' => true,
        ], $expression->getConditions());
    }

    /**
     * Test an OR conjunction wraps in `$or`.
     *
     * @return void
     */
    public function testOrConjunction(): void
    {
        $expression = new QueryExpression([], '$or');
        $expression->add(['title' => 'foo']);
        $expression->add(['title' => 'bar']);

        $this->assertEquals([
            '$or' => [
                ['title' => 'foo'],
                ['title' => 'bar'],
            ],
        ], $expression->getConditions());
    }

    /**
     * Test nested QueryExpression conditions are compiled.
     *
     * @return void
     */
    public function testNestedExpression(): void
    {
        $nested = new QueryExpression([], '$or');
        $nested->add(['title' => 'foo']);
        $nested->add(['title' => 'bar']);

        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);
        $expression->add($nested);

        $this->assertEquals([
            'author_id' => 1,
            '$or' => [
                ['title' => 'foo'],
                ['title' => 'bar'],
            ],
        ], $expression->getConditions());
    }

    /**
     * Test a ComparisonExpression is compiled into its Mongo shape.
     *
     * @return void
     */
    public function testComparisonExpressionInside(): void
    {
        $expression = new QueryExpression();
        $expression->add([
            new ComparisonExpression('age', 18, '>'),
        ]);

        $this->assertEquals([
            'age' => ['$gt' => 18],
        ], $expression->getConditions());
    }

    /**
     * Test setConjunction / getConjunction accessors.
     *
     * @return void
     */
    public function testConjunctionAccessors(): void
    {
        $expression = new QueryExpression();
        $this->assertSame('$and', $expression->getConjunction());

        $expression->setConjunction('$or');
        $this->assertSame('$or', $expression->getConjunction());
        $this->assertSame($expression, $expression->setConjunction('$or'));
    }

    /**
     * Switching conjunction must move already-stored conditions instead of
     * orphaning them (previously compiled to `[]` with an
     * "Undefined array key" warning).
     *
     * @return void
     */
    public function testConjunctionSwitchKeepsConditions(): void
    {
        $expression = new QueryExpression(['a' => 1]);
        $expression->setConjunction('$or');
        $this->assertSame('$or', $expression->getConjunction());
        $this->assertSame(['$or' => [['a' => 1]]], $expression->getConditions());
    }

    /**
     * Test the equals()/notEquals() helpers compile comparisons.
     *
     * @return void
     */
    public function testEqAndNotEq(): void
    {
        $expression = new QueryExpression();
        $expression->equals('author_id', 1);
        $this->assertEquals(['author_id' => 1], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notEquals('author_id', 1);
        $this->assertEquals(['author_id' => ['$ne' => 1]], $expression->getConditions());
    }

    /**
     * Test the comparison range helpers compile comparisons.
     *
     * @return void
     */
    public function testComparisonHelpers(): void
    {
        $expression = new QueryExpression();
        $expression->greaterThan('min_age', 18)->greaterThanOrEquals('from_age', 18)->lessThan('max_age', 65)->lessThanOrEquals('to_age', 65);

        $this->assertEquals([
            'min_age' => ['$gt' => 18],
            'from_age' => ['$gte' => 18],
            'max_age' => ['$lt' => 65],
            'to_age' => ['$lte' => 65],
        ], $expression->getConditions());
    }

    /**
     * Test the in()/notIn() helpers compile `$in` / `$nin`.
     *
     * @return void
     */
    public function testInAndNotIn(): void
    {
        $expression = new QueryExpression();
        $expression->in('status', ['a', 'b']);
        $this->assertEquals([
            'status' => ['$in' => ['a', 'b']],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notIn('status', ['a', 'b']);
        $this->assertEquals([
            'status' => ['$nin' => ['a', 'b']],
        ], $expression->getConditions());
    }

    /**
     * Test the between()/notBetween() helpers compile ranges.
     *
     * @return void
     */
    public function testBetweenAndNotBetween(): void
    {
        $expression = new QueryExpression();
        $expression->between('age', 18, 65);
        $this->assertEquals([
            'age' => ['$gte' => 18, '$lte' => 65],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notBetween('age', 18, 65);
        $this->assertEquals([
            'age' => ['$not' => ['$gte' => 18, '$lte' => 65]],
        ], $expression->getConditions());
    }

    /**
     * Test the like()/notLike() helpers compile SQL patterns,
     * and regex()/notRegex() pass raw patterns through.
     *
     * Empty options are omitted from the wire shape.
     *
     * @return void
     */
    public function testLikeAndNotLike(): void
    {
        $expression = new QueryExpression();
        $expression->like('name', 'j%');
        $this->assertEquals([
            'name' => ['$regex' => '^j.*$'],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notLike('name', 'j%');
        $this->assertEquals([
            'name' => ['$not' => ['$regex' => '^j.*$']],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->regex('name', '^j');
        $this->assertEquals([
            'name' => ['$regex' => '^j'],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notRegex('name', '^j');
        $this->assertEquals([
            'name' => ['$not' => ['$regex' => '^j']],
        ], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->regex('name', '^j', 'i');
        $this->assertEquals([
            'name' => ['$regex' => '^j', '$options' => 'i'],
        ], $expression->getConditions());
    }

    /**
     * Test the isNull()/isNotNull() helpers compile null comparisons.
     *
     * @return void
     */
    public function testIsNullAndIsNotNull(): void
    {
        $expression = new QueryExpression();
        $expression->isNull('deleted');
        $this->assertEquals(['deleted' => null], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->isNotNull('deleted');
        $this->assertEquals(['deleted' => ['$ne' => null]], $expression->getConditions());
    }

    /**
     * Test the exists()/notExists() helpers compile `$exists`.
     *
     * @return void
     */
    public function testExistsAndNotExists(): void
    {
        $expression = new QueryExpression();
        $expression->exists('deleted');
        $this->assertEquals(['deleted' => ['$exists' => true]], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->notExists('deleted');
        $this->assertEquals(['deleted' => ['$exists' => false]], $expression->getConditions());
    }

    /**
     * Test the not() helper negates a condition group.
     *
     * @return void
     */
    public function testNot(): void
    {
        $expression = new QueryExpression();
        $expression->not(['a' => 1]);
        $this->assertEquals(['$nor' => [['a' => 1]]], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->not(new ComparisonExpression('a', 1, '$eq'));
        $this->assertEquals(['$nor' => [['a' => 1]]], $expression->getConditions());
    }

    /**
     * Test the expression implements Countable.
     *
     * @return void
     */
    public function testCount(): void
    {
        $expression = new QueryExpression();
        $this->assertSame(0, count($expression));

        $expression->equals('author_id', 1)->greaterThan('age', 18);
        $this->assertSame(2, count($expression));
    }

    /**
     * Test iterateParts replaces visited parts.
     *
     * @return void
     */
    public function testIterateParts(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);
        $expression->add(['published' => true]);

        $expression->iterateParts(function ($part, &$key) {
            if ($part === ['author_id' => 1]) {
                return ['author_id' => 2];
            }

            return $part;
        });

        $this->assertEquals([
            'author_id' => 2,
            'published' => true,
        ], $expression->getConditions());
    }

    /**
     * Test hasNestedExpression detects nested expression objects.
     *
     * @return void
     */
    public function testHasNestedExpression(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);
        $this->assertFalse($expression->hasNestedExpression());

        $expression->add(new ComparisonExpression('age', 18, '>'));
        $this->assertTrue($expression->hasNestedExpression());
    }

    /**
     * Test clone deep-clones nested expressions.
     *
     * @return void
     */
    public function testClone(): void
    {
        $nested = new QueryExpression();
        $nested->add(['a' => 1]);

        $expression = new QueryExpression();
        $expression->add($nested);

        $clone = clone $expression;
        $clone->add(['b' => 2]);

        $this->assertEquals([
            'a' => 1,
        ], $expression->getConditions());
        $this->assertEquals([
            'a' => 1,
            'b' => 2,
        ], $clone->getConditions());
    }

    /**
     * Test traverse visits the expression and its children.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertNotEmpty($visited);
        $this->assertInstanceOf(QueryExpression::class, $visited[0]);
    }

    /**
     * Test the builder exposes query expressions.
     *
     * @return void
     */
    public function testBuilderNewExpr(): void
    {
        $builder = new QueryBuilder();
        $expression = $builder->newExpr(['author_id' => 1]);

        $this->assertInstanceOf(QueryExpression::class, $expression);
        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new QueryExpression();
        $expression->add(['author_id' => 1]);

        $sql = $expression->sql(new ValueBinder());
        $this->assertJson($sql);
        $this->assertSame('{"author_id":1}', $sql);
    }

    /**
     * Test the and() helper returns a new AND expression.
     *
     * @return void
     */
    public function testAndHelper(): void
    {
        $expression = new QueryExpression();
        $result = $expression->and(['author_id' => 1]);

        $this->assertInstanceOf(QueryExpression::class, $result);
        $this->assertEquals(['author_id' => 1], $result->getConditions());
    }

    /**
     * Test the or() helper returns a new OR expression.
     *
     * @return void
     */
    public function testOrHelper(): void
    {
        $expression = new QueryExpression();
        $result = $expression->or(['author_id' => 1]);

        $this->assertInstanceOf(QueryExpression::class, $result);
        $this->assertEquals(['$or' => [['author_id' => 1]]], $result->getConditions());
    }

    /**
     * Test the and() helper accepts a closure and invokes it with a fresh AND expression.
     *
     * @return void
     */
    public function testAndHelperWithClosure(): void
    {
        $expression = new QueryExpression();
        $result = $expression->and(fn($exp) => $exp->add(['a' => 1])->add(['b' => 2]));

        $this->assertInstanceOf(QueryExpression::class, $result);
        $this->assertSame('$and', $result->getConjunction());
        $this->assertEquals(['a' => 1, 'b' => 2], $result->getConditions());
    }

    /**
     * Test the or() helper accepts a closure and invokes it with a fresh OR expression.
     *
     * @return void
     */
    public function testOrHelperWithClosure(): void
    {
        $expression = new QueryExpression();
        $result = $expression->or(fn($exp) => $exp->add(['b' => 2])->add(['c' => 3]));

        $this->assertInstanceOf(QueryExpression::class, $result);
        $this->assertSame('$or', $result->getConjunction());
        $this->assertEquals(['$or' => [['b' => 2], ['c' => 3]]], $result->getConditions());
    }

    /**
     * Test the not() helper accepts a closure.
     *
     * @return void
     */
    public function testNotHelperWithClosure(): void
    {
        $expression = new QueryExpression();
        $result = $expression->not(fn($exp) => $exp->add(['a' => 1]));

        $this->assertEquals(['$nor' => [['a' => 1]]], $result->getConditions());
    }

    /**
     * Test the nor() helper joins branches with $nor.
     *
     * @return void
     */
    public function testNorHelper(): void
    {
        $expression = new QueryExpression();
        $result = $expression->nor(['a' => 1]);

        $this->assertInstanceOf(QueryExpression::class, $result);
        $this->assertSame('$nor', $result->getConjunction());
        $this->assertEquals(['$nor' => [['a' => 1]]], $result->getConditions());

        $expression = new QueryExpression();
        $result = $expression->nor(fn($exp) => $exp->add(['a' => 1])->add(['b' => 2]));

        $this->assertEquals(['$nor' => [['a' => 1], ['b' => 2]]], $result->getConditions());
    }

    /**
     * Test the distinct-from helpers compile null-safe comparisons.
     *
     * @return void
     */
    public function testDistinctFromHelpers(): void
    {
        $expression = new QueryExpression();
        $expression->isDistinctFrom('status', 'draft');
        $this->assertEquals(['status' => ['$ne' => 'draft']], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->isNotDistinctFrom('status', 'draft');
        $this->assertEquals(['status' => 'draft'], $expression->getConditions());
    }

    /**
     * Test tupleIn compiles single-field and composite tuples.
     *
     * @return void
     */
    public function testTupleIn(): void
    {
        $expression = new QueryExpression();
        $expression->tupleIn(['status'], [[1], [2]]);
        $this->assertEquals(['status' => ['$in' => [1, 2]]], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->tupleIn(['a', 'b'], [[1, 10], [2, 20]]);
        $this->assertEquals(
            ['$or' => [['a' => 1, 'b' => 10], ['a' => 2, 'b' => 20]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test inOrNull/notInOrNull compile the null-tolerant `$or` shape.
     *
     * @return void
     */
    public function testInOrNullHelpers(): void
    {
        $expression = new QueryExpression();
        $expression->inOrNull('status', [1, 2]);
        $this->assertEquals(
            ['$or' => [['status' => ['$in' => [1, 2]]], ['status' => null]]],
            $expression->getConditions(),
        );

        $expression = new QueryExpression();
        $expression->notInOrNull('status', [1, 2]);
        $this->assertEquals(
            ['$or' => [['status' => ['$nin' => [1, 2]]], ['status' => null]]],
            $expression->getConditions(),
        );
    }

    /**
     * Test add() splits mixed arrays and ignores scalar list items.
     *
     * @return void
     */
    public function testAddMixedAndScalarList(): void
    {
        $expression = new QueryExpression();
        $expression->add(['a' => 1, ['b' => 2]]);
        $this->assertEquals(['a' => 1, 'b' => 2], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->add(['a' => 1]);
        $expression->add(['raw']);
        $this->assertEquals(['a' => 1], $expression->getConditions());
    }

    /**
     * Test add() resolves deferred predicates before storing conditions.
     *
     * @return void
     */
    public function testAddResolvesPredicates(): void
    {
        $expression = new QueryExpression();
        $expression->add(['age' => greaterThan(18)]);
        $this->assertEquals(['age' => ['$gt' => 18]], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->add(['status' => inOrNull([1, 2])]);
        $this->assertEquals(
            ['$or' => [['status' => ['$in' => [1, 2]]], ['status' => null]]],
            $expression->getConditions(),
        );

        $expression = new QueryExpression();
        $expression->add(['AND' => ['age' => greaterThan(18)]]);
        $this->assertEquals(['AND' => ['age' => ['$gt' => 18]]], $expression->getConditions());
    }

    /**
     * Test add() rejects predicates without a field key.
     *
     * @return void
     */
    public function testAddPredicateWithoutFieldKey(): void
    {
        $expression = new QueryExpression();

        $this->expectException(InvalidArgumentException::class);
        $expression->add([greaterThan(1)]);
    }

    /**
     * Test add() rejects operator keys combined with predicates.
     *
     * @return void
     */
    public function testAddPredicateWithOperatorKey(): void
    {
        $expression = new QueryExpression();

        $this->expectException(InvalidArgumentException::class);
        $expression->add(['age >' => greaterThan(1)]);
    }

    /**
     * Test equalFields compiles field-to-field and correlated comparisons.
     *
     * @return void
     */
    public function testEqualFields(): void
    {
        $expression = new QueryExpression();
        $expression->equalFields('author_id', 'user_id');
        $this->assertEquals(
            ['$expr' => ['$eq' => ['$author_id', '$user_id']]],
            $expression->getConditions(),
        );

        $ref = outerRef('_id');
        $expression = new QueryExpression();
        $expression->equalFields($ref, 'author_id');

        $conditions = $expression->getConditions();
        $this->assertSame($ref, $conditions['author_id']);

        $ref = outerRef('_id');
        $expression = new QueryExpression();
        $expression->equalFields('author_id', $ref);

        $conditions = $expression->getConditions();
        $this->assertSame($ref, $conditions['author_id']);
        $this->assertInstanceOf(OuterRef::class, $ref);
    }

    /**
     * Test equalFields rejects two outer references.
     *
     * @return void
     */
    public function testEqualFieldsTwoOuterRefs(): void
    {
        $expression = new QueryExpression();

        $this->expectException(InvalidArgumentException::class);
        $expression->equalFields(outerRef('a'), outerRef('b'));
    }

    /**
     * Test traverse visits nested expression objects.
     *
     * @return void
     */
    public function testTraverseNestedExpression(): void
    {
        $nested = new ComparisonExpression('age', 18, '>');
        $expression = new QueryExpression();
        $expression->add($nested);

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(2, $visited);
        $this->assertSame($expression, $visited[0]);
        $this->assertSame($nested, $visited[1]);
    }

    /**
     * Test getConditions merges operator fragments on the same field.
     *
     * @return void
     */
    public function testGetConditionsMergesSameField(): void
    {
        $expression = new QueryExpression();
        $expression->add(['age' => ['$gt' => 1]]);
        $expression->add(['age' => ['$lt' => 5]]);
        $this->assertEquals(['age' => ['$gt' => 1, '$lt' => 5]], $expression->getConditions());

        $expression = new QueryExpression();
        $expression->add(['a' => 1]);
        $expression->add(['a' => 2]);
        $this->assertEquals(['a' => 2], $expression->getConditions());
    }

    /**
     * Test and()/or() accept expression objects.
     *
     * @return void
     */
    public function testAndOrWithExpression(): void
    {
        $expression = new QueryExpression();

        $and = $expression->and(new ComparisonExpression('a', 1, '$eq'));
        $this->assertEquals(['a' => 1], $and->getConditions());

        $or = $expression->or(new ComparisonExpression('a', 1, '$eq'));
        $this->assertEquals(['$or' => [['a' => 1]]], $or->getConditions());
    }

    /**
     * Test in() accepts an expression for the value list without compiling it.
     *
     * @return void
     */
    public function testInWithExpressionValues(): void
    {
        $expression = new QueryExpression();
        $result = $expression->in('status', new QueryExpression(['a' => 1]));

        $this->assertSame($expression, $result);
        $this->assertSame(1, count($expression));
    }
}
