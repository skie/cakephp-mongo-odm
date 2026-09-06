<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Query;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Pipeline;
use Crustum\Mongo\Database\Aggregation\Stage\RawStage;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\ODM\ResultSet as OdmResultSet;
use Crustum\Mongo\Test\TestCase\Database\QueryAssertsTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the `SelectQuery::paginate()` facet pagination.
 */
#[CoversClass(SelectQuery::class)]
class SelectQueryPaginateTest extends TestCase
{
    use QueryAssertsTrait;

    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
    }

    /**
     * Test paginating without prior stages wraps empty branches with skip 0.
     *
     * @return void
     */
    public function testPaginateWithoutPriorStages(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->paginate(10);

        $compiled = $query->compile();
        $this->assertQueryType('aggregate', $compiled);
        $this->assertPipeline(
            [
                [
                    '$facet' => [
                        'docs' => [['$skip' => 0], ['$limit' => 10]],
                        'count' => [['$count' => 'totalElements']],
                    ],
                ],
            ],
            $compiled,
        );
    }

    /**
     * Test prior stages are duplicated into both facet branches.
     *
     * @return void
     */
    public function testPaginateDuplicatesPriorStages(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query
            ->where(['status' => 'active'])
            ->orderBy(['created' => 'desc'])
            ->paginate(20, 5);

        $compiled = $query->compile();
        $this->assertQueryType('aggregate', $compiled);
        $stages = [
            ['$match' => ['status' => 'active']],
            ['$sort' => ['created' => -1]],
        ];
        $this->assertPipeline(
            [
                [
                    '$facet' => [
                        'docs' => [...$stages, ['$skip' => 80], ['$limit' => 20]],
                        'count' => [...$stages, ['$count' => 'totalElements']],
                    ],
                ],
            ],
            $compiled,
        );
    }

    /**
     * Test paginate with explicit pipeline stages duplicates them as well.
     *
     * @return void
     */
    public function testPaginateDuplicatesPipelineStages(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query
            ->pipeline([['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]]])
            ->paginate(10, 2);

        $compiled = $query->compile();
        $stages = [
            ['$group' => ['_id' => '$author_id', 'total' => ['$sum' => 1]]],
        ];
        $this->assertPipeline(
            [
                [
                    '$facet' => [
                        'docs' => [...$stages, ['$skip' => 10], ['$limit' => 10]],
                        'count' => [...$stages, ['$count' => 'totalElements']],
                    ],
                ],
            ],
            $compiled,
        );
    }

    /**
     * Test paginate is fluent.
     *
     * @return void
     */
    public function testPaginateIsFluent(): void
    {
        $query = new SelectQuery($this->connection, 'articles');

        $this->assertSame($query, $query->paginate(10));
    }

    /**
     * Test the default page skips nothing.
     *
     * @return void
     */
    public function testPaginateDefaultPageSkipsNothing(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->paginate(10);

        $facet = $query->compile()['pipeline'][0]['$facet'];

        $this->assertSame([['$skip' => 0], ['$limit' => 10]], $facet['docs']);
    }

    /**
     * Test the generated facet passes pipeline validation.
     *
     * @return void
     */
    public function testPaginateFacetPassesPipelineValidation(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query
            ->where(['status' => 'active'])
            ->orderBy(['created' => 'desc'])
            ->paginate(10, 3);

        $stages = $query->compile()['pipeline'];
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        foreach ($stages as $stage) {
            $pipeline->addStage(RawStage::fromWire($builder, $stage));
        }

        $this->assertSame($stages, $pipeline->compile());
    }

    /**
     * Test paginate rejects a page size below 1.
     *
     * @return void
     */
    public function testPaginateRejectsZeroPerPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must specify at least 1 element per page.');

        (new SelectQuery($this->connection, 'articles'))->paginate(0);
    }

    /**
     * Test paginate rejects a negative page size.
     *
     * @return void
     */
    public function testPaginateRejectsNegativePerPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('You must specify at least 1 element per page.');

        (new SelectQuery($this->connection, 'articles'))->paginate(-3);
    }

    /**
     * Test paginate rejects page zero with the interpolated page number.
     *
     * @return void
     */
    public function testPaginateRejectsZeroPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The page 0 does not exist.');

        (new SelectQuery($this->connection, 'articles'))->paginate(10, 0);
    }

    /**
     * Test paginate rejects a negative page with the interpolated page number.
     *
     * @return void
     */
    public function testPaginateRejectsNegativePage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The page -2 does not exist.');

        (new SelectQuery($this->connection, 'articles'))->paginate(10, -2);
    }

    /**
     * Test paginate rejects a limit set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsPreExistingLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->limit(10)->paginate(10);
    }

    /**
     * Test paginate rejects a skip set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsPreExistingSkip(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->skip(5)->paginate(10);
    }

    /**
     * Test paginate rejects an offset set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsPreExistingOffset(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->offset(5)->paginate(10);
    }

    /**
     * Test paginate rejects a raw `$skip` stage set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsRawSkipStage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))
            ->pipeline([['$skip' => 5]])
            ->paginate(10);
    }

    /**
     * Test paginate rejects a raw `$limit` stage set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsRawLimitStage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))
            ->pipeline([['$limit' => 5]])
            ->paginate(10);
    }

    /**
     * Test paginate rejects a raw `$count` stage set before pagination.
     *
     * @return void
     */
    public function testPaginateRejectsRawCountStage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))
            ->pipeline([['$count' => 'total']])
            ->paginate(10);
    }

    /**
     * Test a second paginate call is rejected.
     *
     * @return void
     */
    public function testPaginateRejectsSecondCall(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A Paging stage has already been added.');

        (new SelectQuery($this->connection, 'articles'))->paginate(10)->paginate(5, 2);
    }

    /**
     * Test paginate after page is rejected as a conflict.
     *
     * @return void
     */
    public function testPaginateRejectsAfterPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->page(2)->paginate(10);
    }

    /**
     * Test the conflict guard wins over the page-size guard.
     *
     * @return void
     */
    public function testPaginateConflictWinsOverPerPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->skip(5)->paginate(0);
    }

    /**
     * Test a limit added after paginate fails at compile time.
     *
     * @return void
     */
    public function testPaginateRejectsLateLimitAtCompile(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->paginate(10)->limit(5);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        $query->compile();
    }

    /**
     * Test page with a limit still computes skip from that limit.
     *
     * @return void
     */
    public function testPageWithLimit(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->page(3, 10);

        $this->assertOptions(['limit' => 10, 'skip' => 20], $query->compile());
    }

    /**
     * Test page without a limit defaults to 25.
     *
     * @return void
     */
    public function testPageDefaultLimit(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->page(2);

        $this->assertOptions(['limit' => 25, 'skip' => 25], $query->compile());
    }

    /**
     * Test page keeps an already-set limit.
     *
     * @return void
     */
    public function testPageKeepsLimit(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->limit(5)->page(2);

        $this->assertOptions(['limit' => 5, 'skip' => 5], $query->compile());
    }

    /**
     * Test page below 1 keeps its own distinct message.
     *
     * @return void
     */
    public function testPageBelowOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pages must start at 1.');

        (new SelectQuery($this->connection, 'articles'))->page(0);
    }

    /**
     * Test page then paginate is rejected as a conflict.
     *
     * @return void
     */
    public function testPageThenPaginateConflicts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'A Paging stage cannot be added if a Skip, Limit, or Count stage is already in the pipeline.',
        );

        (new SelectQuery($this->connection, 'articles'))->page(2)->paginate(10);
    }

    /**
     * Test a paginated query compiles to an aggregate without find options.
     *
     * @return void
     */
    public function testPaginateCompilesToAggregate(): void
    {
        $query = new SelectQuery($this->connection, 'articles');
        $query->paginate(10);

        $compiled = $query->compile();

        $this->assertQueryType('aggregate', $compiled);
        $this->assertArrayHasKey('pipeline', $compiled);
        $this->assertArrayHasKey('$facet', $compiled['pipeline'][0]);
        $this->assertArrayNotHasKey('limit', $compiled['options']);
        $this->assertArrayNotHasKey('skip', $compiled['options']);
    }

    /**
     * Test a full paginated round trip against the collection.
     *
     * @return void
     */
    public function testPaginateRoundTrip(): void
    {
        $collection = $this->connection->getCollection('paginate_roundtrip_test');
        $collection->deleteMany([]);

        $documents = [];
        for ($n = 1; $n <= 7; $n++) {
            $documents[] = ['n' => $n];
        }

        $collection->insertMany($documents);

        $query = new SelectQuery($this->connection, 'paginate_roundtrip_test');
        $results = $query->orderBy(['n' => 1])->paginate(3, 2)->all();

        $rows = $results->toArray();
        $this->assertCount(1, $rows);

        $docs = $rows[0]['docs'] ?? null;
        $this->assertIsArray($docs);
        $this->assertSame([4, 5, 6], array_column($docs, 'n'));
        $this->assertSame(7, $results->totalElements());
        $this->assertSame(3, $results->totalPages(3));

        $collection->deleteMany([]);
    }

    /**
     * Test the ODM result set delegates facet unwrapping.
     *
     * @return void
     */
    public function testOdmResultSetDelegatesPaging(): void
    {
        $rows = [
            [
                'docs' => [['n' => 1], ['n' => 2]],
                'count' => [['totalElements' => 7]],
            ],
        ];
        $results = new OdmResultSet($rows);

        $this->assertSame(7, $results->totalElements());
        $this->assertSame(3, $results->totalPages(3));
        $this->assertSame([['n' => 1], ['n' => 2]], $results->first()['docs']);
    }
}
