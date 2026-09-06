<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Datasource\Paging;

use Cake\Datasource\ConnectionManager;
use Cake\Datasource\Paging\Exception\PageOutOfBoundsException;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Datasource\Paging\FacetPaginator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the single-round-trip `$facet` paginator.
 */
#[CoversClass(FacetPaginator::class)]
class FacetPaginatorTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * @var string
     */
    protected string $collection = 'paginator_test';

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
        $this->connection->getCollection($this->collection)->deleteMany([]);
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->connection->getCollection($this->collection)->deleteMany([]);
        parent::tearDown();
    }

    /**
     * Test pagination executes the query exactly once.
     *
     * @return void
     */
    public function testPaginateExecutesOnce(): void
    {
        $this->seed(7);

        $query = new class ($this->connection, 'paginator_test') extends SelectQuery {
            public static int $executions = 0;

            /**
             * Counts executions before delegating to the parent.
             *
             * @return mixed
             */
            public function execute(): mixed
            {
                static::$executions++;

                return parent::execute();
            }
        };
        $query::$executions = 0;
        $query->orderBy(['n' => 1]);

        $result = (new FacetPaginator())->paginate($query, 2, 3);

        $this->assertSame(1, $query::$executions);
        $this->assertSame([4, 5, 6], array_column($result->toArray(), 'n'));
    }

    /**
     * Test the caller's query is left unmutated.
     *
     * @return void
     */
    public function testLeavesOriginalQueryUnmutated(): void
    {
        $this->seed(7);

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $before = $query->compile();

        (new FacetPaginator())->paginate($query, 2, 3);

        $this->assertEquals($before, $query->compile());
        $this->assertSame('find', $query->compile()['type']);
    }

    /**
     * Test the configured default page size is used when none is given.
     *
     * @return void
     */
    public function testUsesDefaultPerPage(): void
    {
        $this->seed(7);

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $result = (new FacetPaginator(3))->paginate($query, 2);

        $this->assertSame(3, $result->perPage());
        $this->assertSame([4, 5, 6], array_column($result->toArray(), 'n'));
        $this->assertSame(7, $result->totalCount());
        $this->assertSame(3, $result->pageCount());
    }

    /**
     * Test a page size above the maximum is clamped.
     *
     * @return void
     */
    public function testClampsPerPageToMaxLimit(): void
    {
        $this->seed(7);

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $result = (new FacetPaginator(20, 5))->paginate($query, 1, 50);

        $this->assertSame(5, $result->perPage());
        $this->assertSame([1, 2, 3, 4, 5], array_column($result->toArray(), 'n'));
        $this->assertSame(7, $result->totalCount());
        $this->assertSame(2, $result->pageCount());
    }

    /**
     * Test a page below 1 is rejected.
     *
     * @return void
     */
    public function testRejectsPageBelowOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The page 0 does not exist.');

        $query = new SelectQuery($this->connection, $this->collection);

        (new FacetPaginator())->paginate($query, 0);
    }

    /**
     * Test constructor rejects a default page size below 1.
     *
     * @return void
     */
    public function testConstructorRejectsInvalidDefaultPerPage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FacetPaginator(0);
    }

    /**
     * Test constructor rejects a maximum limit below 1.
     *
     * @return void
     */
    public function testConstructorRejectsInvalidMaxLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FacetPaginator(20, 0);
    }

    /**
     * Test a page beyond the last one throws with cake paging params.
     *
     * @return void
     */
    public function testThrowsOutOfBounds(): void
    {
        $this->seed(7);

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        try {
            (new FacetPaginator())->paginate($query, 5, 3);
            $this->fail('Expected PageOutOfBoundsException was not thrown.');
        } catch (PageOutOfBoundsException $pageOutOfBoundsException) {
            $this->assertSame(5, $pageOutOfBoundsException->getAttributes()['requestedPage']);
            $this->assertSame(3, $pageOutOfBoundsException->getAttributes()['pagingParams']['pageCount']);
        }
    }

    /**
     * Test an empty collection returns an empty first page without throwing.
     *
     * @return void
     */
    public function testEmptyCollectionReturnsPageOne(): void
    {
        $query = new SelectQuery($this->connection, $this->collection);

        $first = (new FacetPaginator())->paginate($query, 1, 5);
        $beyond = (new FacetPaginator())->paginate($query, 4, 5);

        foreach ([$first, $beyond] as $result) {
            $this->assertSame([], $result->toArray());
            $this->assertSame(0, $result->totalCount());
            $this->assertSame(0, $result->pageCount());
            $this->assertSame(1, $result->currentPage());
            $this->assertFalse($result->hasPrevPage());
            $this->assertFalse($result->hasNextPage());
        }
    }

    /**
     * Test page math over a multi-page collection.
     *
     * @return void
     */
    public function testAccessorsMath(): void
    {
        $this->seed(21);

        $paginator = new FacetPaginator();

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $middle = $paginator->paginate($query, 3, 5);

        $this->assertSame([11, 12, 13, 14, 15], array_column($middle->toArray(), 'n'));
        $this->assertSame(21, $middle->totalCount());
        $this->assertSame(5, $middle->pageCount());
        $this->assertSame(3, $middle->currentPage());
        $this->assertSame(5, $middle->perPage());
        $this->assertSame(5, $middle->count());
        $this->assertTrue($middle->hasPrevPage());
        $this->assertTrue($middle->hasNextPage());

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $first = $paginator->paginate($query, 1, 5);

        $this->assertFalse($first->hasPrevPage());
        $this->assertTrue($first->hasNextPage());

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $last = $paginator->paginate($query, 5, 5);

        $this->assertSame([21], array_column($last->toArray(), 'n'));
        $this->assertSame(1, $last->count());
        $this->assertTrue($last->hasPrevPage());
        $this->assertFalse($last->hasNextPage());
    }

    /**
     * Test the cake paging params shape carried by the result.
     *
     * @return void
     */
    public function testPagingParamsShape(): void
    {
        $this->seed(7);

        $query = new SelectQuery($this->connection, $this->collection);
        $query->orderBy(['n' => 1]);

        $result = (new FacetPaginator())->paginate($query, 2, 3);

        $this->assertSame(7, $result->pagingParam('totalCount'));
        $this->assertSame(3, $result->pagingParam('pageCount'));
        $this->assertSame(2, $result->pagingParam('currentPage'));
        $this->assertSame(3, $result->pagingParam('perPage'));
        $this->assertSame(3, $result->pagingParam('count'));
        $this->assertSame(4, $result->pagingParam('start'));
        $this->assertSame(6, $result->pagingParam('end'));
        $this->assertSame(
            ['totalCount', 'pageCount', 'currentPage', 'perPage', 'count'],
            array_intersect(
                ['totalCount', 'pageCount', 'currentPage', 'perPage', 'count'],
                array_keys($result->pagingParams()),
            ),
        );
        $this->assertSame(
            array_column($result->toArray(), 'n'),
            array_column(iterator_to_array($result->items()), 'n'),
        );
        $decoded = json_decode((string)json_encode($result), true);
        $this->assertSame(array_column($result->toArray(), 'n'), array_column($decoded, 'n'));
        $this->assertSame($result->toArray(), iterator_to_array($result));
    }

    /**
     * Seeds the test collection with numbered documents.
     *
     * @param int $count The document count.
     * @return void
     */
    protected function seed(int $count): void
    {
        $documents = [];
        for ($n = 1; $n <= $count; $n++) {
            $documents[] = ['n' => $n];
        }

        $this->connection->getCollection($this->collection)->insertMany($documents);
    }
}
