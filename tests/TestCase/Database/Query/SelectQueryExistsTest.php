<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Query;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Test\TestCase\Database\QueryAssertsTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

use function Crustum\Mongo\Database\Expression\outerRef;

/**
 * Tests correlated `whereExists()` / `whereNotExists()` / `whereInQuery()` /
 * `whereNotInQuery()` semi-joins (plan 78: correlation inside the subquery
 * via `outerRef()`, no KV map, no builder closure).
 *
 * Compile-shape tests only; end-to-end behavior lives in
 * `Crustum\Mongo\Test\TestCase\ODM\Query\SelectQueryExistsTest`.
 */
#[CoversClass(SelectQuery::class)]
class SelectQueryExistsTest extends TestCase
{
    use QueryAssertsTrait;

    protected Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    public function testWhereExistsCompilesLookupTriple(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $this->assertQueryType('aggregate', $compiled);
        $this->assertPipeline(
            [
                [
                    '$lookup' => [
                        'from' => 'orders',
                        'let' => ['source__id' => '$_id'],
                        'pipeline' => [
                            ['$match' => ['$expr' => ['$eq' => ['$author_id', '$$source__id']]]],
                            ['$limit' => 1],
                        ],
                        'as' => '__exists_0',
                    ],
                ],
                ['$match' => ['__exists_0' => ['$ne' => []]]],
                ['$unset' => '__exists_0'],
            ],
            $compiled,
        );
    }

    public function testWhereNotExistsUsesEqEmpty(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereNotExists($sub);

        $compiled = $query->compile();
        $this->assertPipeline(
            [
                [
                    '$lookup' => [
                        'from' => 'orders',
                        'let' => ['source__id' => '$_id'],
                        'pipeline' => [
                            ['$match' => ['$expr' => ['$eq' => ['$author_id', '$$source__id']]]],
                            ['$limit' => 1],
                        ],
                        'as' => '__exists_0',
                    ],
                ],
                ['$match' => ['__exists_0' => ['$eq' => []]]],
                ['$unset' => '__exists_0'],
            ],
            $compiled,
        );
    }

    public function testEqualFieldsSpellingMatchesArraySpelling(): void
    {
        $arraySub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $fluentSub = (new SelectQuery($this->connection, 'orders'))
            ->where(fn($exp) => $exp->equalFields('author_id', outerRef('_id')));

        $arrayCompiled = (new SelectQuery($this->connection, 'authors'))->whereExists($arraySub)->compile();
        $fluentCompiled = (new SelectQuery($this->connection, 'authors'))->whereExists($fluentSub)->compile();

        $this->assertSame($arrayCompiled['pipeline'], $fluentCompiled['pipeline']);
    }

    public function testCompoundKeysAnded(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['shop' => outerRef('shop'), 'sku' => outerRef('sku')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['shop' => '$shop', 'sku' => '$sku'], $lookup['let']);
        $this->assertSame(
            [
                '$match' => [
                    '$expr' => [
                        '$and' => [
                            ['$eq' => ['$shop', '$$shop']],
                            ['$eq' => ['$sku', '$$sku']],
                        ],
                    ],
                ],
            ],
            $lookup['pipeline'][0],
        );
    }

    public function testOperatorCorrelation(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['stock >' => outerRef('min_stock')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['min_stock' => '$min_stock'], $lookup['let']);
        $this->assertSame(
            ['$match' => ['$expr' => ['$gt' => ['$stock', '$$min_stock']]]],
            $lookup['pipeline'][0],
        );
    }

    public function testPlainConditionsBecomeLeadingMatch(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['status' => 'active'])
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['status' => 'active']], $lookup['pipeline'][0]);
        $this->assertArrayHasKey('$expr', $lookup['pipeline'][1]['$match']);
        $this->assertSame(['$limit' => 1], $lookup['pipeline'][2]);
    }

    public function testOrNestedMarkerCompiles(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['OR' => [['author_id' => outerRef('_id')], ['status' => 'active']]]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['status' => 'active']], $lookup['pipeline'][0]);
        $this->assertSame(
            ['$match' => ['$expr' => ['$eq' => ['$author_id', '$$source__id']]]],
            $lookup['pipeline'][1],
        );
    }

    public function testChainedExistsUseUniqueAliases(): void
    {
        $first = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $second = (new SelectQuery($this->connection, 'audits'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))
            ->whereExists($first)
            ->whereNotExists($second);

        $compiled = $query->compile();
        $this->assertSame('__exists_0', $compiled['pipeline'][0]['$lookup']['as']);
        $this->assertSame(['__exists_0' => ['$ne' => []]], $compiled['pipeline'][1]['$match']);
        $this->assertSame(['$unset' => '__exists_0'], $compiled['pipeline'][2]);
        $this->assertSame('__exists_1', $compiled['pipeline'][3]['$lookup']['as']);
        $this->assertSame(['__exists_1' => ['$eq' => []]], $compiled['pipeline'][4]['$match']);
        $this->assertSame(['$unset' => '__exists_1'], $compiled['pipeline'][5]);
    }

    public function testWhereInQueryAcceptsSingleEquality(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereInQuery($sub);

        $compiled = $query->compile();
        $this->assertSame('__exists_0', $compiled['pipeline'][0]['$lookup']['as']);
        $this->assertSame(['__exists_0' => ['$ne' => []]], $compiled['pipeline'][1]['$match']);
    }

    public function testWhereInQueryRejectsExtraConditions(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['status' => 'active'])
            ->where(['author_id' => outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('whereExists()');
        $query->whereInQuery($sub);
    }

    public function testWhereInQueryRejectsCompoundCorrelation(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['shop' => outerRef('shop'), 'sku' => outerRef('sku')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('single equality');
        $query->whereInQuery($sub);
    }

    public function testZeroMarkersThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['status' => 'active']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no outer reference');
        $query->whereExists($sub);
    }

    public function testInnerLimitThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->limit(1);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not define limit');
        $query->whereExists($sub);
    }

    public function testInnerSortThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->orderBy(['created' => 'DESC']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not define sort');
        $query->whereExists($sub);
    }

    public function testInnerProjectionThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->select(['author_id'])
            ->where(['author_id' => outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('leading join');
        $query->whereExists($sub);
    }

    public function testInnerPipelineThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->pipeline([['$project' => ['author_id' => 1]]]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('other than leading join');
        $query->whereExists($sub);
    }

    public function testNestedSemiJoinThrows(): void
    {
        $inner = (new SelectQuery($this->connection, 'audits'))
            ->where(['author_id' => outerRef('_id')]);
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->whereExists($inner);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('nested semi-joins');
        $query->whereExists($sub);
    }

    public function testJoinPrefixIsSplicedIntoInnerPipeline(): void
    {
        $sub = (new SelectQuery($this->connection, 'tags'))
            ->join(['jt' => 'authors_tags'], fn($q) => $q->where(
                fn($exp) => $exp->equalFields('tags._id', 'jt.tag_id'),
            ))
            ->where(['jt.author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame('tags', $lookup['from']);
        $this->assertSame(['source__id' => '$_id'], $lookup['let']);
        $this->assertEquals(
            [
                [
                    '$lookup' => [
                        'from' => 'authors_tags',
                        'as' => 'jt',
                        'let' => ['source__id' => '$_id'],
                        'pipeline' => [
                            ['$match' => ['$expr' => ['$eq' => ['$$source__id', '$tag_id']]]],
                        ],
                    ],
                ],
                ['$match' => ['jt' => ['$ne' => []]]],
                ['$unwind' => ['path' => '$jt', 'preserveNullAndEmptyArrays' => false]],
                ['$match' => ['$expr' => ['$eq' => ['$jt.author_id', '$$source__id']]]],
                ['$limit' => 1],
            ],
            $lookup['pipeline'],
        );
        $this->assertSame(['__exists_0' => ['$ne' => []]], $compiled['pipeline'][1]['$match']);
    }

    public function testCrossConnectionThrows(): void
    {
        // Same database name, different connection instance: the semi-join
        // runs inside the outer aggregate, so it requires the same
        // connection, not merely the same database name.
        $other = new Connection($this->connection->config());
        $sub = (new SelectQuery($other, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('share the outer query connection');
        $query->whereExists($sub);
    }

    public function testSelectQueryAsWhereValueThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['status' => 'active']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('whereExists()/whereInQuery()');
        $query->where(['author_id' => $sub]);
    }

    public function testStandaloneSubqueryCompileThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('outerRef()');
        $sub->compile();
    }

    public function testOuterRefRejectsDollarPrefix(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bare field path');
        outerRef('$_id');
    }

    public function testEqualFieldsRejectsTwoMarkers(): void
    {
        $query = new SelectQuery($this->connection, 'orders');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at most one outerRef()');
        $query->where(fn($exp) => $exp->equalFields(outerRef('_id'), outerRef('author_id')));
    }

    public function testPaginateKeepsSemiJoinInsideFacetBranches(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))
            ->whereExists($sub)
            ->paginate(2);

        $compiled = $query->compile();
        $this->assertQueryType('aggregate', $compiled);
        $facet = $compiled['pipeline'][0]['$facet'];
        foreach (['docs', 'count'] as $branch) {
            $this->assertArrayHasKey($branch, $facet);
            $stages = $facet[$branch];
            $this->assertSame('orders', $stages[0]['$lookup']['from']);
            $this->assertSame(['__exists_0' => ['$ne' => []]], $stages[1]['$match']);
            $this->assertSame(['$unset' => '__exists_0'], $stages[2]);
        }
        $this->assertSame(['$skip' => 0], $facet['docs'][3]);
        $this->assertSame(['$limit' => 2], $facet['docs'][4]);
    }

    public function testWhereNotInQueryCompilesEqEmpty(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereNotInQuery($sub);

        $compiled = $query->compile();
        $this->assertSame('__exists_0', $compiled['pipeline'][0]['$lookup']['as']);
        $this->assertSame(['__exists_0' => ['$eq' => []]], $compiled['pipeline'][1]['$match']);
        $this->assertSame(['$unset' => '__exists_0'], $compiled['pipeline'][2]);
    }

    public function testWhereNotInQueryRejectsExtraConditions(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['status' => 'active'])
            ->where(['author_id' => outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('whereExists()');
        $query->whereNotInQuery($sub);
    }

    public function testWhereNotInQueryRejectsCompoundCorrelation(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['shop' => outerRef('shop'), 'sku' => outerRef('sku')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('single equality');
        $query->whereNotInQuery($sub);
    }

    public function testWhereNotInQueryRejectsNonEqualityOperator(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['stock >' => outerRef('min_stock')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('single equality');
        $query->whereNotInQuery($sub);
    }

    public function testEmptyCollectionThrows(): void
    {
        $sub = (new SelectQuery($this->connection))
            ->where(['author_id' => outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must target a collection');
        $query->whereExists($sub);
    }

    public function testInnerSkipThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->skip(5);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must not define skip');
        $query->whereExists($sub);
    }

    public function testInnerGroupThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->groupBy(['author_id']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('group/having/distinct/select');
        $query->whereExists($sub);
    }

    public function testInnerHavingThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->groupBy(['author_id'])
            ->having(['author_id' => 'x']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('group/having/distinct/select');
        $query->whereExists($sub);
    }

    public function testInnerDistinctThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => outerRef('_id')])
            ->distinct(['author_id']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('group/having/distinct/select');
        $query->whereExists($sub);
    }

    public function testAndSingleCorrelationFlattens(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['AND' => [['author_id' => outerRef('_id')]]]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(
            ['$match' => ['$expr' => ['$eq' => ['$author_id', '$$source__id']]]],
            $lookup['pipeline'][0],
        );
        $this->assertSame(['$limit' => 1], $lookup['pipeline'][1]);
    }

    public function testNorMixedCompiles(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['$nor' => [['author_id' => outerRef('_id')], ['status' => 'active']]]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['$nor' => [['status' => 'active']]]], $lookup['pipeline'][0]);
        $this->assertArrayHasKey('$expr', $lookup['pipeline'][1]['$match']);
    }

    public function testAllCorrelatedOrBranchesDropGroup(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['OR' => [['author_id' => outerRef('_id')], ['shop' => outerRef('shop')]]]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['source__id' => '$_id', 'shop' => '$shop'], $lookup['let']);
        $this->assertSame(
            [
                '$match' => [
                    '$expr' => [
                        '$and' => [
                            ['$eq' => ['$author_id', '$$source__id']],
                            ['$eq' => ['$shop', '$$shop']],
                        ],
                    ],
                ],
            ],
            $lookup['pipeline'][0],
        );
    }

    public function testOperatorVariantsCompile(): void
    {
        foreach (['>' => '$gt', '>=' => '$gte', '<' => '$lt', '<=' => '$lte', '!=' => '$ne'] as $suffix => $operator) {
            $sub = (new SelectQuery($this->connection, 'orders'))
                ->where(["stock {$suffix}" => outerRef('min_stock')]);
            $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

            $compiled = $query->compile();
            $lookup = $compiled['pipeline'][0]['$lookup'];
            $this->assertSame(
                ['$match' => ['$expr' => [$operator => ['$stock', '$$min_stock']]]],
                $lookup['pipeline'][0],
                "Failed for suffix {$suffix}",
            );
        }
    }

    public function testOperatorMapMixedCorrelatedAndPlain(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['stock' => ['$gt' => outerRef('min_stock'), '$lt' => 100]]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['stock' => ['$lt' => 100]]], $lookup['pipeline'][0]);
        $this->assertSame(
            ['$match' => ['$expr' => ['$gt' => ['$stock', '$$min_stock']]]],
            $lookup['pipeline'][1],
        );
    }

    public function testInvalidOperatorThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => ['$in' => outerRef('_id')]]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot be used with operator `$in`');
        $query->whereExists($sub);
    }

    public function testNestedOuterRefInOperatorMapThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['stock' => ['$gt' => ['nested' => outerRef('min_stock')]]]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('direct field comparison');
        $query->whereExists($sub);
    }

    public function testNonOperatorMapWithOuterRefThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['author_id' => ['alias' => outerRef('_id')]]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('direct field comparison');
        $query->whereExists($sub);
    }

    public function testMalformedOrGroupThrows(): void
    {
        // `parse()` passes `$`-keyed groups with non-array values through
        // verbatim, so the shape guard in `splitCorrelatedFilter()` fires
        // through the public `where()` + `whereExists()` path.
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['$or' => 'not-an-array']);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported `$or` group shape');
        $query->whereExists($sub);
    }

    public function testMalformedAndBranchThrows(): void
    {
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['$and' => ['not-an-array-branch']]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsupported `$and` branch shape');
        $query->whereExists($sub);
    }

    public function testBareOuterRefThrows(): void
    {
        // List-form conditions keep non-array values verbatim, so a bare
        // marker reaches the correlation splitter and is rejected loudly.
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where([outerRef('_id')]);
        $query = new SelectQuery($this->connection, 'authors');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('direct field comparison');
        $query->whereExists($sub);
    }

    public function testListFormPlainConditionPassesThrough(): void
    {
        // List-form (numeric-key) plain values are kept as-is and land in
        // the leading `$match` of the `$lookup` pipeline.
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['active', 'author_id' => outerRef('_id')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['$match' => ['active']], $lookup['pipeline'][0]);
        $this->assertSame(
            ['$match' => ['$expr' => ['$eq' => ['$author_id', '$$source__id']]]],
            $lookup['pipeline'][1],
        );
        $this->assertSame(['$limit' => 1], $lookup['pipeline'][2]);
    }

    public function testSemiJoinVariableCollisionSuffixes(): void
    {
        // Both outers sanitize to the same `let` base (`a/b` → `a_b`,
        // colliding with `a_b`), so the second one gains a numeric suffix.
        $sub = (new SelectQuery($this->connection, 'orders'))
            ->where(['f1' => outerRef('a/b'), 'f2' => outerRef('a_b')]);
        $query = (new SelectQuery($this->connection, 'authors'))->whereExists($sub);

        $compiled = $query->compile();
        $lookup = $compiled['pipeline'][0]['$lookup'];
        $this->assertSame(['a_b' => '$a/b', 'a_b_2' => '$a_b'], $lookup['let']);
    }
}
