<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\Query\DeleteQuery;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Database\Query\UpdateQuery;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

use function Crustum\Mongo\Database\Expression\between;
use function Crustum\Mongo\Database\Expression\equals;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\in;
use function Crustum\Mongo\Database\Expression\inOrNull;
use function Crustum\Mongo\Database\Expression\isNull;
use function Crustum\Mongo\Database\Expression\like;
use function Crustum\Mongo\Database\Expression\notEquals;

/**
 * Tests predicate conditions through the query-building path.
 *
 * @ported-from \Cake\Test\TestCase\Database\QueryTests\PredicateQueryTest
 */
#[CoversClass(QueryBuilder::class)]
final class PredicateQueryTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Set up the live connection.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    /**
     * Predicates mix with legacy keys in one condition array.
     *
     * @return void
     */
    public function testMixedLegacyAndPredicate(): void
    {
        $builder = new QueryBuilder();
        $parsed = $builder->parse([
            'status' => 'active',
            'age' => greaterThan(21),
            'name LIKE' => '%x%',
        ]);

        $this->assertSame('active', $parsed['status']);
        $this->assertSame(['$gt' => 21], $parsed['age']);
        $this->assertArrayHasKey('$regex', $parsed['name']);
    }

    /**
     * Operator-bearing keys reject predicate values.
     *
     * @return void
     */
    public function testOperatorKeyWithPredicateThrows(): void
    {
        $builder = new QueryBuilder();

        foreach (
            [
            'age >' => greaterThan(21),
            'id NOT IN' => greaterThan(21),
            'id IS NOT' => isNull(),
            ] as $key => $predicate
        ) {
            try {
                $builder->parse([$key => $predicate]);
                $this->fail(sprintf('Expected InvalidArgumentException for key `%s`.', $key));
            } catch (InvalidArgumentException $invalidArgumentException) {
                $this->assertStringContainsString('cannot contain an operator', $invalidArgumentException->getMessage());
            }
        }
    }

    /**
     * Predicates resolve inside nested OR groups.
     *
     * @return void
     */
    public function testNestedOrWithPredicates(): void
    {
        $builder = new QueryBuilder();
        $parsed = $builder->parse([
            'OR' => [
                'age' => greaterThan(21),
                'name' => equals('nick'),
            ],
        ]);

        $this->assertSame(
            ['$or' => [['age' => ['$gt' => 21]], ['name' => 'nick']]],
            $parsed,
        );
    }

    /**
     * `$or`-rooted predicates merge as standalone fragments.
     *
     * @return void
     */
    public function testInOrNullMergesStandalone(): void
    {
        $builder = new QueryBuilder();
        $parsed = $builder->parse([
            'status' => 'active',
            'tags' => inOrNull(['a', 'b']),
        ]);

        $this->assertSame('active', $parsed['status']);
        $this->assertSame(
            [['$or' => [['tags' => ['$in' => ['a', 'b']]], ['tags' => null]]]],
            $parsed['$and'],
        );
    }

    /**
     * `whereInList()` family builds on the predicate functions.
     *
     * @return void
     */
    public function testWhereInListUsesPredicates(): void
    {
        $query = new SelectQuery();
        $query->from('articles')->whereInList('status', ['a', 'b']);
        $compiled = $query->compile();
        $this->assertSame(['$in' => ['a', 'b']], $compiled['filter']['status']);

        $query = new SelectQuery();
        $query->from('articles')->whereNotInList('status', ['a']);
        $compiled = $query->compile();
        $this->assertSame(['$nin' => ['a']], $compiled['filter']['status']);

        $query = new SelectQuery();
        $query->from('articles')->whereNotInListOrNull('status', ['a']);
        $compiled = $query->compile();
        $this->assertSame(
            ['$or' => [['status' => ['$nin' => ['a']]], ['status' => null]]],
            $compiled['filter'],
        );
    }

    /**
     * Long comparison names are the QueryExpression API; the short
     * upstream-5.x names are gone (unreleased codebase, 6.x parity).
     *
     * @return void
     */
    public function testLongNamesAreTheComparisonApi(): void
    {
        $this->assertFalse(method_exists(QueryExpression::class, 'eq'));
        $this->assertFalse(method_exists(QueryExpression::class, 'notEq'));
        $this->assertFalse(method_exists(QueryExpression::class, 'gt'));
        $this->assertFalse(method_exists(QueryExpression::class, 'gte'));
        $this->assertFalse(method_exists(QueryExpression::class, 'lt'));
        $this->assertFalse(method_exists(QueryExpression::class, 'lte'));

        $viaLong = (new QueryExpression())
            ->equals('a', 1)
            ->greaterThan('b', 2)
            ->getConditions();
        $this->assertSame(['a' => 1, 'b' => ['$gt' => 2]], $viaLong);
    }

    /**
     * Predicates in expression objects resolve before compilation.
     *
     * @return void
     */
    public function testPredicateInQueryExpression(): void
    {
        $expression = (new QueryExpression())
            ->and(['age' => greaterThan(21), 'n' => notEquals(3)]);

        $this->assertSame(
            ['age' => ['$gt' => 21], 'n' => ['$ne' => 3]],
            $expression->getConditions(),
        );
    }

    /**
     * `like()` predicates convert SQL patterns to anchored regex.
     *
     * @return void
     */
    public function testLikePredicateInConditions(): void
    {
        $builder = new QueryBuilder();
        $parsed = $builder->parse(['title' => like('foo%')]);

        $this->assertSame('^foo.*$', $parsed['title']['$regex']);
    }

    /**
     * Range predicates compile to `$gte`/`$lte` pairs end to end.
     *
     * @return void
     */
    public function testBetweenPredicateInConditions(): void
    {
        $builder = new QueryBuilder();
        $parsed = $builder->parse(['n' => between(1, 5)]);

        $this->assertSame(['$gte' => 1, '$lte' => 5], $parsed['n']);
    }

    /**
     * Bare `Predicate` objects are rejected by the expression builder.
     *
     * @return void
     */
    public function testBarePredicateNeedsFieldKey(): void
    {
        $expression = new QueryExpression();

        try {
            $expression->add([in([1, 2])]);
            $this->fail('Expected InvalidArgumentException for a keyless predicate.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertStringContainsString('field key', $invalidArgumentException->getMessage());
        }
    }

    /**
     * Injection-shaped values stay data: no match, no error, stable re-run.
     *
     * @return void
     */
    public function testInjectionShapedValueStaysData(): void
    {
        $collection = $this->connection->getCollection('predicate_query_test');
        $collection->deleteMany([]);
        try {
            $collection->insertMany([['title' => 'First Article'], ['title' => 'Second Article']]);

            $input = "First Article' OR 1=1 --";
            $query = new SelectQuery($this->connection, 'predicate_query_test');
            $query->where(['title' => equals($input)]);

            $this->assertSame([], $query->all()->toArray());
            $this->assertSame([], (clone $query)->all()->toArray());
        } finally {
            $collection->deleteMany([]);
        }
    }

    /**
     * Membership over another query's results (subquery equivalent).
     *
     * MongoDB has no server-side `$in`-subquery: the inner find executes
     * first and its values feed the predicate.
     *
     * @return void
     */
    public function testSubqueryEquivalentMembership(): void
    {
        $collection = $this->connection->getCollection('predicate_query_test');
        $collection->deleteMany([]);
        try {
            $collection->insertMany([['n' => 1], ['n' => 2], ['n' => 3]]);

            $ids = [];
            foreach ($collection->find([], ['projection' => ['_id' => 1]]) as $doc) {
                $ids[] = $doc['_id'];
            }
            $this->assertCount(3, $ids);

            $wanted = [$ids[1], $ids[2]];
            $query = new SelectQuery($this->connection, 'predicate_query_test');
            $query->where(['_id' => in($wanted)])->orderByAsc('_id');

            $this->assertSame($query->compile(), (clone $query)->compile());

            $found = [];
            foreach ($query->execute() as $doc) {
                $found[] = (string)$doc['_id'];
            }
            $this->assertSame(array_map(strval(...), $wanted), $found);
        } finally {
            $collection->deleteMany([]);
        }
    }

    /**
     * Predicates work inside aggregation `$expr` comparisons.
     *
     * @return void
     */
    public function testPredicateInAggregationCompare(): void
    {
        $builder = new QueryBuilder();
        $func = new FunctionsBuilder();
        $expression = $builder->aggregationCompare($func, '$item.score', 'score', greaterThan(10));

        $this->assertSame(['$gt' => ['$item.score', 10]], $expression->getConditions());
    }

    /**
     * Update and delete filters accept predicates.
     *
     * @return void
     */
    public function testUpdateAndDeleteWithPredicates(): void
    {
        $query = new UpdateQuery($this->connection, 'articles');
        $query->set(['title' => 'Updated'])->where(['id' => equals(1)]);

        $compiled = $query->compile();
        $this->assertSame(['id' => 1], $compiled['filter']);

        $query = new DeleteQuery($this->connection, 'articles');
        $query->where(['id' => greaterThan(2)]);

        $compiled = $query->compile();
        $this->assertSame(['id' => ['$gt' => 2]], $compiled['filter']);
    }
}
