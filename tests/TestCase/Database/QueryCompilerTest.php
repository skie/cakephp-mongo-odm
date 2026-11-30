<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\Database\Expression\QueryExpression as CakeQueryExpression;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\OrderByExpression;
use Crustum\Mongo\Database\Expression\OrderClauseExpression;
use Crustum\Mongo\Database\Expression\OuterRef;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\Query\QueryCompiler;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;

use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\lessThan;
use function Crustum\Mongo\Database\Expression\notLike;

/**
 * Tests the QueryCompiler class.
 *
 * Adapted from cake50/tests/TestCase/Database/QueryCompilerTest.php. Instead of
 * SQL strings, the compiled shape is asserted: `['type', 'filter', 'options']`
 * for find and `['type', 'pipeline', 'options']` for aggregate.
 *
 * @inspired-by \Cake\Test\TestCase\Database\QueryCompilerTest
 */
class QueryCompilerTest extends TestCase
{
    use QueryAssertsTrait;

    /**
     * The compiler under test.
     *
     * @var \Crustum\Mongo\Database\Query\QueryCompiler
     */
    protected QueryCompiler $compiler;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->compiler = new QueryCompiler();
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        unset($this->compiler);
    }

    /**
     * Test a plain find compiles with the find type.
     *
     * @return void
     */
    public function testSelectFrom(): void
    {
        $this->compiler->select('*');
        $result = $this->compiler->compile();

        $this->assertQueryType('find', $result);
        $this->assertFilter([], $result);
        $this->assertSame(['projection' => ['*' => 1], 'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']], $result['options']);
    }

    /**
     * Test a where clause compiles into the filter.
     *
     * @return void
     */
    public function testSelectWhere(): void
    {
        $this->compiler->select('*')->where(['author_id' => 1]);
        $result = $this->compiler->compile();

        $this->assertQueryType('find', $result);
        $this->assertFilter(['author_id' => 1], $result);
    }

    /**
     * Test conditions with comparison predicates.
     *
     * @return void
     */
    public function testWhereOperators(): void
    {
        $this->compiler->where(['age' => greaterThan(18)]);
        $result = $this->compiler->compile();

        $this->assertFilter(['age' => ['$gt' => 18]], $result);
    }

    /**
     * Test where with an `$or` array.
     *
     * @return void
     */
    public function testWhereOr(): void
    {
        $this->compiler->where(['OR' => [
            'title' => 'foo',
            'body' => 'bar',
        ]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['$or' => [
            ['title' => 'foo'],
            ['body' => 'bar'],
        ]], $result);
    }

    /**
     * Test multiple where calls merge conditions.
     *
     * @return void
     */
    public function testWhereMergesConditions(): void
    {
        $this->compiler
            ->where(['author_id' => 1])
            ->where(['published' => true]);
        $result = $this->compiler->compile();

        $this->assertFilter(['author_id' => 1, 'published' => true], $result);
    }

    /**
     * Test where with overwrite replaces existing conditions.
     *
     * @return void
     */
    public function testWhereOverwrite(): void
    {
        $this->compiler
            ->where(['author_id' => 1])
            ->where(['published' => true], true);
        $result = $this->compiler->compile();

        $this->assertFilter(['published' => true], $result);
    }

    /**
     * Test andWhere combines conditions with `$and`.
     *
     * @return void
     */
    public function testAndWhere(): void
    {
        $this->compiler
            ->where(['author_id' => 1])
            ->andWhere(['published' => true]);
        $result = $this->compiler->compile();

        $this->assertFilter([
            '$and' => [
                ['author_id' => 1],
                ['published' => true],
            ],
        ], $result);
    }

    /**
     * Test andWhere without a prior condition acts like where.
     *
     * @return void
     */
    public function testAndWhereNoPreviousCondition(): void
    {
        $this->compiler->andWhere(['published' => true]);
        $result = $this->compiler->compile();

        $this->assertFilter(['published' => true], $result);
    }

    /**
     * Test projection builds from a field list.
     *
     * @return void
     */
    public function testSelectFields(): void
    {
        $this->compiler->select(['title', 'body']);
        $result = $this->compiler->compile();

        $this->assertOptions(['projection' => ['title' => 1, 'body' => 1]], $result);
    }

    /**
     * Test projection with exclusion values is preserved.
     *
     * @return void
     */
    public function testSelectWithExclusion(): void
    {
        $this->compiler->select(['body' => 0]);
        $result = $this->compiler->compile();

        $this->assertOptions(['projection' => ['body' => 0]], $result);
    }

    /**
     * Test select overwrites the projection.
     *
     * @return void
     */
    public function testSelectOverwrite(): void
    {
        $this->compiler
            ->select(['title'])
            ->select(['body'], true);
        $result = $this->compiler->compile();

        $this->assertOptions(['projection' => ['body' => 1]], $result);
    }

    /**
     * Test orderBy compiles into sort options.
     *
     * @return void
     */
    public function testOrderBy(): void
    {
        $this->compiler->orderBy(['title' => 'desc']);
        $result = $this->compiler->compile();

        $this->assertOptions(['sort' => ['title' => -1]], $result);
    }

    /**
     * Test orderBy with a direction string.
     *
     * @return void
     */
    public function testOrderByString(): void
    {
        $this->compiler->orderBy('title');
        $result = $this->compiler->compile();

        $this->assertOptions(['sort' => ['title' => 1]], $result);
    }

    /**
     * Test limit and skip options.
     *
     * @return void
     */
    public function testLimitAndSkip(): void
    {
        $this->compiler->limit(10)->skip(20);
        $result = $this->compiler->compile();

        $this->assertOptions(['limit' => 10, 'skip' => 20], $result);
    }

    /**
     * Test additional options are merged.
     *
     * @return void
     */
    public function testOptions(): void
    {
        $this->compiler->options(['hint' => ['_id' => 1]]);
        $result = $this->compiler->compile();

        $this->assertOptions(['hint' => ['_id' => 1]], $result);
    }

    /**
     * Test a pipeline compiles as an aggregate.
     *
     * @return void
     */
    public function testPipelineCompilesAsAggregate(): void
    {
        $this->compiler->pipeline([
            ['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]],
        ]);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertPipeline([
            ['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]],
        ], $result);
    }

    /**
     * Test multiple pipeline stages are appended.
     *
     * @return void
     */
    public function testPipelineAppendsStages(): void
    {
        $this->compiler->pipeline([
            ['$match' => ['author_id' => 1]],
            ['$sort' => ['created' => -1]],
        ]);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertPipeline([
            ['$match' => ['author_id' => 1]],
            ['$sort' => ['created' => -1]],
        ], $result);
    }

    /**
     * Test a single stage array is treated as one stage.
     *
     * @return void
     */
    public function testPipelineSingleStage(): void
    {
        $this->compiler->pipeline(['$match' => ['author_id' => 1]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$match' => ['author_id' => 1]],
        ], $result);
    }

    /**
     * Test that filter/sort/projection are folded into an aggregate pipeline.
     *
     * @return void
     */
    public function testAggregateFoldsQueryParts(): void
    {
        $this->compiler
            ->where(['author_id' => 1])
            ->orderBy(['created' => 'desc'])
            ->select(['title'])
            ->skip(5)
            ->limit(10)
            ->pipeline([
                ['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]],
            ]);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertPipeline([
            ['$match' => ['author_id' => 1]],
            ['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]],
            ['$sort' => ['created' => -1]],
            ['$project' => ['title' => 1]],
            ['$skip' => 5],
            ['$limit' => 10],
        ], $result);
    }

    /**
     * Test that the $match prepend is skipped for $search heads.
     *
     * @return void
     */
    public function testMatchPrependSkippedForSearchHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$search' => ['index' => 'default', 'text' => ['path' => 'title', 'query' => 'mongo']]]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$search' => ['index' => 'default', 'text' => ['path' => 'title', 'query' => 'mongo']]],
        ], $result);
    }

    /**
     * Test that the $match prepend is skipped for $geoNear heads.
     *
     * @return void
     */
    public function testMatchPrependSkippedForGeoNearHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$geoNear' => ['near' => [1.0, 2.0], 'distanceField' => 'd']]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$geoNear' => ['near' => [1.0, 2.0], 'distanceField' => 'd']],
        ], $result);
    }

    /**
     * Test that the $match prepend is skipped for $indexStats heads.
     *
     * @return void
     */
    public function testMatchPrependSkippedForIndexStatsHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$indexStats' => []]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$indexStats' => []],
        ], $result);
    }

    /**
     * Test that the $match prepend is skipped for $vectorSearch heads.
     *
     * @return void
     */
    public function testMatchPrependSkippedForVectorSearchHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$vectorSearch' => [
                'index' => 'default',
                'path' => 'embedding',
                'queryVector' => [1.0, 2.0],
                'numCandidates' => 10,
                'limit' => 5,
            ]]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([['$vectorSearch' => [
            'index' => 'default',
            'path' => 'embedding',
            'queryVector' => [1.0, 2.0],
            'numCandidates' => 10,
            'limit' => 5,
        ]]], $result);
    }

    /**
     * Test that the $match prepend is skipped for $changeStream heads.
     *
     * @return void
     */
    public function testMatchPrependSkippedForChangeStreamHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$changeStream' => []]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$changeStream' => []],
        ], $result);
    }

    /**
     * Test that the $match prepend is kept for ordinary heads.
     *
     * @return void
     */
    public function testMatchPrependKeptForOrdinaryHead(): void
    {
        $this->compiler
            ->where(['status' => 'active'])
            ->pipeline([['$group' => ['_id' => '$author_id']]]);
        $result = $this->compiler->compile();

        $this->assertPipeline([
            ['$match' => ['status' => 'active']],
            ['$group' => ['_id' => '$author_id']],
        ], $result);
    }

    /**
     * Test the expression builder is exposed.
     *
     * @return void
     */
    public function testExpr(): void
    {
        $this->assertInstanceOf(QueryBuilder::class, $this->compiler->expr());
        $this->assertSame($this->compiler->expr(), $this->compiler->expr());
    }

    /**
     * Test reset returns the compiler to a pristine state.
     *
     * @return void
     */
    public function testReset(): void
    {
        $this->compiler
            ->where(['author_id' => 1])
            ->select(['title'])
            ->orderBy(['created' => 'desc'])
            ->limit(10)
            ->skip(5)
            ->pipeline([
                ['$group' => ['_id' => '$author_id']],
            ])
            ->options(['hint' => ['_id' => 1]]);

        $this->assertSame($this->compiler, $this->compiler->reset());

        $result = $this->compiler->compile();
        $this->assertQueryType('find', $result);
        $this->assertFilter([], $result);
        $this->assertSame(['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']], $result['options']);
    }

    /**
     * Test getFilter exposes current conditions.
     *
     * @return void
     */
    public function testGetFilter(): void
    {
        $this->compiler->where(['author_id' => 1]);
        $this->assertSame(['author_id' => 1], $this->compiler->getFilter());
    }

    /**
     * Test getProjection exposes current fields.
     *
     * @return void
     */
    public function testGetProjection(): void
    {
        $this->compiler->select(['title', 'body']);
        $this->assertSame(['title' => 1, 'body' => 1], $this->compiler->getProjection());
    }

    /**
     * Test where accepts a Closure returning conditions.
     *
     * @return void
     */
    public function testWhereClosure(): void
    {
        $this->compiler->where(fn(): array => ['author_id' => 1]);
        $result = $this->compiler->compile();

        $this->assertFilter(['author_id' => 1], $result);
    }

    /**
     * Test where accepts a Closure returning a QueryExpression.
     *
     * @return void
     */
    public function testWhereClosureExpression(): void
    {
        $this->compiler->where(fn($builder) => $builder->comparison('author_id', 1, '$eq'));
        $result = $this->compiler->compile();

        $this->assertFilter(['author_id' => 1], $result);
    }

    /**
     * Test where accepts a MongoExpressionInterface.
     *
     * @return void
     */
    public function testWhereExpression(): void
    {
        $expression = new ComparisonExpression('age', 18, '>');
        $this->compiler->where($expression);
        $result = $this->compiler->compile();

        $this->assertFilter(['age' => ['$gt' => 18]], $result);
    }

    /**
     * Test NOT conditions compile to `$nor`.
     *
     * @return void
     */
    public function testWhereNot(): void
    {
        $this->compiler->where(['NOT' => ['a' => 1]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['$nor' => [['a' => 1]]], $result);
    }

    /**
     * Test NOR conditions compile to `$nor` through the group list.
     *
     * @return void
     */
    public function testWhereNor(): void
    {
        $this->compiler->where(['NOR' => [['a' => 1], ['b' => 2]]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['$nor' => [['a' => 1], ['b' => 2]]], $result);
    }

    /**
     * Test nested OR-of-AND compiles to Mongo list form.
     *
     * @return void
     */
    public function testWhereNestedOrAnd(): void
    {
        $this->compiler->where(['OR' => ['a' => 1, 'AND' => ['b' => 2, 'c' => 3]]]);
        $result = $this->compiler->compile();

        $this->assertFilter([
            '$or' => [
                ['a' => 1],
                ['$and' => [['b' => 2], ['c' => 3]]],
            ],
        ], $result);
    }

    /**
     * Test NOT LIKE compiles to a negated regex.
     *
     * @return void
     */
    public function testWhereNotLike(): void
    {
        $this->compiler->where(['name' => notLike('%foo%')]);
        $result = $this->compiler->compile();

        $this->assertFilter(['name' => ['$not' => ['$regex' => '^.*foo.*$']]], $result);
    }

    /**
     * Test select accepts a Closure.
     *
     * @return void
     */
    public function testSelectClosure(): void
    {
        $this->compiler->select(fn(): array => ['title', 'body']);
        $result = $this->compiler->compile();

        $this->assertOptions(['projection' => ['title' => 1, 'body' => 1]], $result);
    }

    /**
     * Test orderBy accepts a Closure.
     *
     * @return void
     */
    public function testOrderByClosure(): void
    {
        $this->compiler->orderBy(fn(): array => ['title' => 'desc']);
        $result = $this->compiler->compile();

        $this->assertOptions(['sort' => ['title' => -1]], $result);
    }

    /**
     * Test orderBy with a string field and direction.
     *
     * @return void
     */
    public function testOrderByStringWithDirection(): void
    {
        $this->compiler->orderBy('title desc');
        $result = $this->compiler->compile();

        $this->assertOptions(['sort' => ['title' => -1]], $result);
    }

    /**
     * Test getLimit exposes the configured limit.
     *
     * @return void
     */
    public function testGetLimit(): void
    {
        $this->compiler->limit(10);
        $this->assertSame(10, $this->compiler->getLimit());

        $this->compiler->limit(null);
        $this->assertNull($this->compiler->getLimit());
    }

    /**
     * Test where with a raw `$or` array is preserved.
     *
     * @return void
     */
    public function testWhereRawDollarOperator(): void
    {
        $this->compiler->where(['$or' => [['a' => 1], ['b' => 2]]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['$or' => [['a' => 1], ['b' => 2]]], $result);
    }

    /**
     * Test a list of condition arrays merges into one filter.
     *
     * @return void
     */
    public function testWhereListMerges(): void
    {
        $this->compiler->where([['a' => 1], ['b' => 2]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['a' => 1, 'b' => 2], $result);
    }

    /**
     * Test same-field predicate conditions merge.
     *
     * @return void
     */
    public function testWhereSameFieldOperators(): void
    {
        $this->compiler->where([['age' => greaterThan(10)], ['age' => lessThan(20)]]);
        $result = $this->compiler->compile();

        $this->assertFilter(['age' => ['$gt' => 10, '$lt' => 20]], $result);
    }

    /**
     * Test accumulator expressions compile through the `$group` stage.
     *
     * @return void
     */
    public function testGroupAccumulators(): void
    {
        $func = new FunctionsBuilder();
        $this->compiler
            ->select([
                'med' => $func->median('$x'),
                'top' => $func->top('$player', ['score' => -1]),
                'topN' => $func->topN(3, ['score' => -1], '$player'),
                'bottom' => $func->bottom('$player', ['score' => -1]),
                'bottomN' => $func->bottomN(3, ['score' => -1], '$player'),
                'covPop' => $func->covariancePop('$a', '$b'),
                'covSamp' => $func->covarianceSamp('$a', '$b'),
                'pct' => $func->percentile('$x', [0.5]),
                'custom' => $func->accumulator('initFn', 'accFn', ['$x'], 'mergeFn'),
            ])
            ->groupBy(['category']);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertSame(
            ['$group' => [
                '_id' => '$category',
                'med' => ['$median' => ['input' => '$x', 'method' => 'approximate']],
                'top' => ['$top' => ['sortBy' => ['score' => -1], 'output' => '$player']],
                'topN' => ['$topN' => ['n' => 3, 'sortBy' => ['score' => -1], 'output' => '$player']],
                'bottom' => ['$bottom' => ['sortBy' => ['score' => -1], 'output' => '$player']],
                'bottomN' => ['$bottomN' => ['n' => 3, 'sortBy' => ['score' => -1], 'output' => '$player']],
                'covPop' => ['$covariancePop' => ['$a', '$b']],
                'covSamp' => ['$covarianceSamp' => ['$a', '$b']],
                'pct' => ['$percentile' => ['input' => '$x', 'p' => [0.5], 'method' => 'approximate']],
                'custom' => ['$accumulator' => [
                    'init' => 'initFn',
                    'accumulate' => 'accFn',
                    'accumulateArgs' => ['$x'],
                    'merge' => 'mergeFn',
                    'lang' => 'js',
                ]],
            ]],
            $result['pipeline'][0],
        );
    }

    /**
     * Test a post-`$group` having clause over an accumulator field.
     *
     * @return void
     */
    public function testGroupAccumulatorWithHaving(): void
    {
        $func = new FunctionsBuilder();
        $this->compiler
            ->select(['med' => $func->median('$score')])
            ->groupBy(['category'])
            ->having(['med' => greaterThan(80)]);
        $result = $this->compiler->compile();

        $this->assertSame(
            ['$group' => [
                '_id' => '$category',
                'med' => ['$median' => ['input' => '$score', 'method' => 'approximate']],
            ]],
            $result['pipeline'][0],
        );
        $this->assertSame(['$match' => ['med' => ['$gt' => 80]]], $result['pipeline'][1]);
    }

    /**
     * Test where() with null and empty string keeps the filter unchanged.
     *
     * @return void
     */
    public function testWhereNullAndEmptyAreNoop(): void
    {
        $this->compiler->where(['a' => 1])->where(null)->where('');
        $result = $this->compiler->compile();

        $this->assertFilter(['a' => 1], $result);
    }

    /**
     * Test where() with a raw string condition.
     *
     * @return void
     */
    public function testWhereStringCondition(): void
    {
        $this->compiler->where('title');
        $result = $this->compiler->compile();

        $this->assertFilter([0 => 'title'], $result);
    }

    /**
     * Test where() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testWhereNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->where(new CakeQueryExpression());
    }

    /**
     * Test where() treats a boolean types argument as overwrite.
     *
     * @return void
     */
    public function testWhereLegacyBoolOverwrite(): void
    {
        $this->compiler->where(['a' => 1])->where(['b' => 2], true);
        $result = $this->compiler->compile();

        $this->assertFilter(['b' => 2], $result);
    }

    /**
     * Test where() merges operators on the same field.
     *
     * @return void
     */
    public function testWhereMergesSameFieldOperators(): void
    {
        $this->compiler->where(['age' => greaterThan(10)])->where(['age' => lessThan(20)]);
        $result = $this->compiler->compile();

        $this->assertFilter(['age' => ['$gt' => 10, '$lt' => 20]], $result);
    }

    /**
     * Test andWhere() with a closure and with a string condition.
     *
     * @return void
     */
    public function testAndWhereClosureAndString(): void
    {
        $this->compiler->where(['a' => 1])->andWhere(fn($builder): array => ['b' => 2]);
        $result = $this->compiler->compile();
        $this->assertFilter(['$and' => [['a' => 1], ['b' => 2]]], $result);

        $compiler = new QueryCompiler();
        $compiler->where(['a' => 1])->andWhere('b');
        $result = $compiler->compile();
        $this->assertFilter(['$and' => [['a' => 1], [0 => 'b']]], $result);
    }

    /**
     * Test andWhere() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testAndWhereNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->andWhere(new CakeQueryExpression());
    }

    /**
     * Test andWhere() casts values with a per-call type map.
     *
     * @return void
     */
    public function testAndWhereWithTypesCastsInteger(): void
    {
        $driver = new MongoDriver(['database' => 'test']);
        $compiler = new QueryCompiler($driver);
        $compiler->where(['a' => 1])->andWhere(['n' => '5'], ['n' => 'integer']);
        $result = $compiler->compile();

        $this->assertSame(5, $result['filter']['$and'][1]['n']);
    }

    /**
     * Test select() with an integer literal uses `$literal`.
     *
     * @return void
     */
    public function testSelectIntLiteral(): void
    {
        $this->compiler->select(5);
        $result = $this->compiler->compile();

        $this->assertOptions(['projection' => ['_c' => ['$literal' => 5]]], $result);
    }

    /**
     * Test select() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testSelectNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->select(new CakeQueryExpression());
    }

    /**
     * Test select() with a Mongo expression value forces an aggregate `$project`.
     *
     * @return void
     */
    public function testSelectMongoExpressionForcesAggregate(): void
    {
        $this->compiler->select(new ComparisonExpression('a', 1, '>'));
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertPipeline([['$project' => ['_c' => ['a' => ['$gt' => 1]]]]], $result);
    }

    /**
     * Test select() maps an aliased field to a `$field` reference.
     *
     * @return void
     */
    public function testSelectAliasedFieldPath(): void
    {
        $this->compiler->select(['nick' => 'title']);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
        $this->assertPipeline([['$project' => ['nick' => '$title']]], $result);
    }

    /**
     * Test select() with numeric keys covers literal and field-ref branches.
     *
     * @return void
     */
    public function testSelectNumericKeys(): void
    {
        $this->compiler->select(['title', 7, ['$literal' => 1], ['a' => 1]]);
        $result = $this->compiler->compile();

        $this->assertQueryType('aggregate', $result);
    }

    /**
     * Test select() with find-projection operators stays on the find path.
     *
     * @return void
     */
    public function testSelectFindProjectionOperatorsStayOnFind(): void
    {
        $this->compiler->select(['tags' => ['$slice' => 2]]);
        $result = $this->compiler->compile();

        $this->assertQueryType('find', $result);
        $this->assertOptions(['projection' => ['tags' => ['$slice' => 2]]], $result);
    }

    /**
     * Test orderBy() with expression objects.
     *
     * @return void
     */
    public function testOrderByExpressions(): void
    {
        $compiler = new QueryCompiler();
        $compiler->orderBy(new OrderByExpression(['title' => -1]));
        $this->assertSame(['title' => -1], $compiler->getSort());

        $compiler = new QueryCompiler();
        $compiler->orderBy(new OrderClauseExpression('title', 'DESC'));
        $this->assertSame(['title' => -1], $compiler->getSort());

        $compiler = new QueryCompiler();
        $compiler->orderBy(new ComparisonExpression('title', 1, '>'));
        $this->assertSame(['title' => 1], $compiler->getSort());
    }

    /**
     * Test orderBy() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testOrderByNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->orderBy(new CakeQueryExpression());
    }

    /**
     * Test orderBy() normalizes list and string directions.
     *
     * @return void
     */
    public function testOrderByListAndStringDirections(): void
    {
        $this->compiler->orderBy(['title'])->orderBy(['name' => 'DESC']);
        $this->assertSame(['title' => 1, 'name' => -1], $this->compiler->getSort());

        $compiler = new QueryCompiler();
        $compiler->orderBy('title DESC');
        $this->assertSame(['title' => -1], $compiler->getSort());
    }

    /**
     * Test distinct() accumulates, overwrites, and compiles to `$group`.
     *
     * @return void
     */
    public function testDistinct(): void
    {
        $this->compiler->distinct('author_id');
        $this->assertSame(['author_id'], $this->compiler->getDistinct());

        $this->compiler->distinct(['category']);
        $this->assertSame(['author_id', 'category'], $this->compiler->getDistinct());

        $this->compiler->distinct(['other'], true);
        $this->assertSame(['other'], $this->compiler->getDistinct());

        $result = $this->compiler->compile();
        $this->assertQueryType('aggregate', $result);
        $this->assertSame(
            ['$group' => ['_id' => '$other', '_doc' => ['$first' => '$$ROOT']]],
            $result['pipeline'][0],
        );
        $this->assertSame(['$replaceRoot' => ['newRoot' => '$_doc']], $result['pipeline'][1]);
    }

    /**
     * Test distinct() with multiple fields groups by a document key.
     *
     * @return void
     */
    public function testDistinctMultipleFields(): void
    {
        $this->compiler->distinct(['a', 'b']);
        $result = $this->compiler->compile();

        $this->assertSame(
            ['$group' => ['_id' => ['a' => '$a', 'b' => '$b'], '_doc' => ['$first' => '$$ROOT']]],
            $result['pipeline'][0],
        );
    }

    /**
     * Test removePipelineStages() removes stages and ignores empty input.
     *
     * @return void
     */
    public function testRemovePipelineStages(): void
    {
        $stage = ['$match' => ['a' => 1]];
        $this->compiler->pipeline([$stage, ['$sort' => ['a' => 1]]]);
        $this->assertSame($this->compiler, $this->compiler->removePipelineStages([]));
        $this->assertCount(2, $this->compiler->getPipeline());

        $this->assertSame($this->compiler, $this->compiler->removePipelineStages([$stage]));
        $this->assertSame([['$sort' => ['a' => 1]]], $this->compiler->getPipeline());
    }

    /**
     * Test getSkip() exposes the configured offset.
     *
     * @return void
     */
    public function testGetSkip(): void
    {
        $this->assertNull($this->compiler->getSkip());
        $this->compiler->skip(7);
        $this->assertSame(7, $this->compiler->getSkip());
    }

    /**
     * Test having() null and empty inputs are a no-op.
     *
     * @return void
     */
    public function testHavingNullAndEmptyAreNoop(): void
    {
        $this->compiler->groupBy('category')->having(['m' => 1])->having(null)->having('');
        $result = $this->compiler->compile();

        $this->assertSame(['$match' => ['m' => 1]], $result['pipeline'][1]);
    }

    /**
     * Test having() with closure, expression, and string forms.
     *
     * @return void
     */
    public function testHavingClosureExpressionString(): void
    {
        $compiler = new QueryCompiler();
        $compiler->groupBy('category')->having(fn($builder): array => ['m' => 1]);
        $this->assertSame(['m' => 1], $compiler->getHaving());

        $compiler = new QueryCompiler();
        $compiler->groupBy('category')->having(new ComparisonExpression('m', 1, '>'));
        $this->assertSame(['m' => ['$gt' => 1]], $compiler->getHaving());

        $compiler = new QueryCompiler();
        $compiler->groupBy('category')->having('m');
        $this->assertSame([0 => 'm'], $compiler->getHaving());
    }

    /**
     * Test having() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testHavingNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->having(new CakeQueryExpression());
    }

    /**
     * Test having() overwrite and same-field operator merging.
     *
     * @return void
     */
    public function testHavingOverwriteAndMerge(): void
    {
        $this->compiler->having(['m' => 1])->having(['n' => 2], [], true);
        $this->assertSame(['n' => 2], $this->compiler->getHaving());

        $compiler = new QueryCompiler();
        $compiler->having(['age' => greaterThan(10)])->having(['age' => lessThan(20)]);
        $this->assertSame(['age' => ['$gt' => 10, '$lt' => 20]], $compiler->getHaving());
    }

    /**
     * Test andHaving() with empty and non-empty state.
     *
     * @return void
     */
    public function testAndHaving(): void
    {
        $compiler = new QueryCompiler();
        $compiler->andHaving(['m' => 1]);
        $this->assertSame(['m' => 1], $compiler->getHaving());

        $compiler->andHaving(['n' => 2]);
        $this->assertSame(['$and' => [['m' => 1], ['n' => 2]]], $compiler->getHaving());

        $compiler = new QueryCompiler();
        $compiler->andHaving(fn($builder): array => ['m' => 1]);
        $this->assertSame(['m' => 1], $compiler->getHaving());
    }

    /**
     * Test andHaving() with a non-Mongo expression throws.
     *
     * @return void
     */
    public function testAndHavingNonMongoExpressionThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->andHaving(new CakeQueryExpression());
    }

    /**
     * Test groupBy() overwrite and expression forms.
     *
     * @return void
     */
    public function testGroupByOverwriteAndExpression(): void
    {
        $this->compiler->groupBy('a')->groupBy('b', true);
        $this->assertSame(['b'], $this->compiler->getGroup());

        $compiler = new QueryCompiler();
        $compiler->groupBy(new ComparisonExpression('a', 1, '>'));
        $this->assertSame(['a'], $compiler->getGroup());
    }

    /**
     * Test `$group` compilation for single and multiple keys with plain fields.
     *
     * @return void
     */
    public function testGroupSingleAndMultiKeyWithPlainField(): void
    {
        $compiler = new QueryCompiler();
        $compiler->select(['title'])->groupBy('category');
        $result = $compiler->compile();
        $this->assertSame(
            ['$group' => ['_id' => '$category', 'title' => ['$first' => '$title']]],
            $result['pipeline'][0],
        );
        $this->assertSame(['$project' => ['title' => 1, '_id' => 0]], $result['pipeline'][1]);

        $compiler = new QueryCompiler();
        $compiler->select(['title'])->groupBy(['a', 'b']);
        $result = $compiler->compile();
        $this->assertSame(
            ['$group' => [
                '_id' => ['a' => '$a', 'b' => '$b'],
                'title' => ['$first' => '$title'],
            ]],
            $result['pipeline'][0],
        );
    }

    /**
     * Test `$group` rewrites `COUNT(*)` sugar to `$sum`.
     *
     * @return void
     */
    public function testGroupCountSugar(): void
    {
        $this->compiler->select(['total' => ['$count' => []]])->groupBy('category');
        $result = $this->compiler->compile();

        $this->assertSame(['$group' => ['_id' => '$category', 'total' => ['$sum' => 1]]], $result['pipeline'][0]);
    }

    /**
     * Test `$group` keeps computed non-aggregate fields via `$first`.
     *
     * @return void
     */
    public function testGroupComputedFieldUsesFirst(): void
    {
        $func = new FunctionsBuilder();
        $this->compiler->select(['doubled' => $func->add('$n', 1)])->groupBy('category');
        $result = $this->compiler->compile();

        $group = $result['pipeline'][0]['$group'];
        $this->assertEquals(['$first' => ['$add' => ['$n', 1]]], $group['doubled']);
    }

    /**
     * Test `$group` skips non-string and bare operators.
     *
     * @return void
     */
    public function testGroupSkipsInvalidOperators(): void
    {
        $this->compiler->select(['a' => [0 => 'x'], 'b' => ['plain' => 1]])->groupBy('category');
        $result = $this->compiler->compile();

        $this->assertSame(['$group' => ['_id' => '$category']], $result['pipeline'][0]);
    }

    /**
     * Test multi-field `$group` with `_id` restores it from the key document.
     *
     * @return void
     */
    public function testGroupProjectionMultiKeyWithId(): void
    {
        $this->compiler->select(['_id', 'name'])->groupBy(['_id', 'name']);
        $result = $this->compiler->compile();

        $project = null;
        foreach ($result['pipeline'] as $stage) {
            if (isset($stage['$project'])) {
                $project = $stage['$project'];
            }
        }
        $this->assertSame(['name' => '$_id.name', '_id' => '$_id._id'], $project);
    }

    /**
     * Test single-field `$group` on `_id` restores it from the key.
     *
     * @return void
     */
    public function testGroupProjectionSingleId(): void
    {
        $this->compiler->select(['_id'])->groupBy('_id');
        $result = $this->compiler->compile();

        $project = null;
        foreach ($result['pipeline'] as $stage) {
            if (isset($stage['$project'])) {
                $project = $stage['$project'];
            }
        }
        $this->assertSame(['_id' => '$_id'], $project);
    }

    /**
     * Test where() with a subquery object throws.
     *
     * @return void
     */
    public function testWhereSubqueryThrows(): void
    {
        $sub = new SelectQuery(null, 'articles');

        $this->expectException(InvalidArgumentException::class);
        $this->compiler->where(['field' => $sub]);
    }

    /**
     * Test where() with an OuterRef marker keeps it verbatim.
     *
     * @return void
     */
    public function testWhereOuterRefPassthrough(): void
    {
        $this->compiler->where(['field' => new OuterRef('other')]);
        $this->assertEquals(['field' => new OuterRef('other')], $this->compiler->getFilter());
    }

    /**
     * Test where() rejects an operator key combined with a predicate.
     *
     * @return void
     */
    public function testWherePredicateWithOperatorKeyThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->compiler->where(['age >' => greaterThan(1)]);
    }

    /**
     * Test where() casts predicate fragments and nested conditions.
     *
     * @return void
     */
    public function testWherePredicateAndNestedCasting(): void
    {
        $driver = new MongoDriver(['database' => 'test']);
        $compiler = new QueryCompiler($driver);
        $compiler->setTypeMap(['n' => 'integer']);
        $compiler->where(['n' => greaterThan('5')]);
        $this->assertSame(['n' => ['$gt' => 5]], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['$or' => [['n' => '5']], 'AND' => ['m' => 1]], ['n' => 'integer']);

        $filter = $compiler->getFilter();
        $this->assertSame(5, $filter['$or'][0]['n']);
    }

    /**
     * Test where() casts `field op` keys and null values.
     *
     * @return void
     */
    public function testWhereFieldOpKeyAndNullCasting(): void
    {
        $driver = new MongoDriver(['database' => 'test']);
        $compiler = new QueryCompiler($driver);
        $compiler->where(['n >' => '5'], ['n' => 'integer']);
        $this->assertSame(['n' => ['$gt' => 5]], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['n' => null], ['n' => 'integer']);
        $this->assertSame(['n' => null], $compiler->getFilter());
    }

    /**
     * Test castValue() branches with and without a driver.
     *
     * @return void
     */
    public function testCastValueBranches(): void
    {
        $driver = new MongoDriver(['database' => 'test']);

        $noDriver = new QueryCompiler();
        $noDriver->where(['n' => '5'], ['n' => 'integer']);
        $this->assertSame(['n' => '5'], $noDriver->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['n' => '5'], ['n' => 'integer']);
        $this->assertSame(['n' => 5], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['tags' => ['1', '2']], ['tags' => 'integer']);
        $this->assertSame(['tags' => [1, 2]], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['n' => ['$gt' => '5']], ['n' => 'integer']);
        $this->assertSame(['n' => ['$gt' => 5]], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['doc' => 'keep'], ['doc' => 'array']);
        $this->assertSame(['doc' => 'keep'], $compiler->getFilter());

        $compiler = new QueryCompiler($driver);
        $compiler->where(['n' => new ComparisonExpression('n', 1, '>')], ['n' => 'integer']);
        $this->assertSame(
            ['n' => ['$elemMatch' => ['n' => ['$gt' => 1]]]],
            $compiler->getFilter(),
        );

        $compiler = new QueryCompiler($driver);
        $compiler->where(['n' => new OuterRef('o')], ['n' => 'integer']);
        $this->assertEquals(['n' => new OuterRef('o')], $compiler->getFilter());
    }

    /**
     * Test having() flattens expressions nested in condition lists.
     *
     * @return void
     */
    public function testHavingFlattensNestedExpressions(): void
    {
        $this->compiler->having([[new ComparisonExpression('m', 1, '>')]]);
        $this->assertSame(['m' => ['$gt' => 1]], $this->compiler->getHaving());
    }
}
