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
}
