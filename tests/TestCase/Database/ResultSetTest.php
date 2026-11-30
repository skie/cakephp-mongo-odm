<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use ArrayIterator;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\ResultSet;
use Generator;
use InvalidArgumentException;
use MongoDB\Model\BSONArray;
use MongoDB\Model\BSONDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the Database ResultSet buffering.
 *
 * Mongo cursors are single-pass iterators: without buffering, combining
 * `first()` / `count()` / `toArray()` on one result set fails with
 * "Cannot rewind a generator that was already run".
 */
#[CoversClass(ResultSet::class)]
class ResultSetTest extends TestCase
{
    /**
     * Terminals can be combined on one single-pass result set.
     *
     * @return void
     */
    public function testFirstCountToArrayOnSinglePassRows(): void
    {
        $rows = static function (): Generator {
            yield ['a' => 1];
            yield ['a' => 2];
        };
        $results = new ResultSet($rows());

        $this->assertSame(['a' => 1], $results->first());
        $this->assertSame(2, $results->count());
        $this->assertSame([['a' => 1], ['a' => 2]], $results->toArray());
    }

    /**
     * Test facet rows expose the total element count.
     *
     * @return void
     */
    public function testTotalElements(): void
    {
        $results = new ResultSet([
            [
                'docs' => [['n' => 1], ['n' => 2], ['n' => 3]],
                'count' => [['totalElements' => 3]],
            ],
        ]);

        $this->assertSame(3, $results->totalElements());
    }

    /**
     * Test empty facet branches report zero without throwing.
     *
     * @return void
     */
    public function testEmptyFacetBranchesReportZero(): void
    {
        $results = new ResultSet([['docs' => [], 'count' => []]]);

        $this->assertSame(0, $results->totalElements());
        $this->assertSame(0, $results->totalPages(5));
    }

    /**
     * Test total pages divide the total, rounding up.
     *
     * @return void
     */
    public function testTotalPages(): void
    {
        $paged = static fn(int $total): ResultSet => new ResultSet([
            ['docs' => [], 'count' => [['totalElements' => $total]]],
        ]);

        $this->assertSame(5, $paged(21)->totalPages(5));
        $this->assertSame(4, $paged(20)->totalPages(5));
        $this->assertSame(0, $paged(0)->totalPages(5));
    }

    /**
     * Test degenerate page sizes report zero pages.
     *
     * @return void
     */
    public function testTotalPagesDegeneratePerPage(): void
    {
        $results = new ResultSet([
            ['docs' => [], 'count' => [['totalElements' => 7]]],
        ]);

        $this->assertSame(0, $results->totalPages(0));
        $this->assertSame(0, $results->totalPages(-1));
    }

    /**
     * Test a missing totalElements value degrades total pages to zero.
     *
     * @return void
     */
    public function testTotalPagesMissingTotalDegradesToZero(): void
    {
        $results = new ResultSet([
            ['docs' => [], 'count' => [['totalElements' => null]]],
        ]);

        $this->assertSame(0, $results->totalPages(5));
    }

    /**
     * Test non-facet shapes throw on the paging accessors.
     *
     * @param array<array-key, mixed> $rows The rows.
     * @return void
     */
    #[DataProvider('nonFacetProvider')]
    public function testNonFacetShapesThrow(array $rows): void
    {
        $results = new ResultSet($rows);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Application not possible, use the GetResult method.');

        $results->totalElements();
    }

    /**
     * Provides non-facet row shapes.
     *
     * @return array<string, array{0: array<array-key, mixed>}>
     */
    public static function nonFacetProvider(): array
    {
        return [
            'missing count' => [[['docs' => []]]],
            'missing docs' => [[['count' => []]]],
            'multi-element' => [[['docs' => [], 'count' => []], ['docs' => [], 'count' => []]]],
            'plain rows' => [[['a' => 1]]],
            'empty' => [[]],
        ];
    }

    /**
     * Test a null totalElements value throws on total elements.
     *
     * @return void
     */
    public function testNullTotalElementsThrows(): void
    {
        $results = new ResultSet([
            ['docs' => [], 'count' => [['totalElements' => null]]],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Application not possible, use the GetResult method.');

        $results->totalElements();
    }

    /**
     * Test non-facet shapes throw on total pages as well.
     *
     * @return void
     */
    public function testNonFacetShapeThrowsOnTotalPages(): void
    {
        $results = new ResultSet([['a' => 1]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Application not possible, use the GetResult method.');

        $results->totalPages(5);
    }

    /**
     * Test first, count, and toArray combine on a paged result set.
     *
     * @return void
     */
    public function testPagedResultSetTerminals(): void
    {
        $rows = static function (): Generator {
            yield [
                'docs' => [['n' => 4], ['n' => 5], ['n' => 6]],
                'count' => [['totalElements' => 7]],
            ];
        };
        $results = new ResultSet($rows());

        $first = $results->first();
        $this->assertSame([['n' => 4], ['n' => 5], ['n' => 6]], $first['docs']);
        $this->assertSame(1, $results->count());
        $this->assertCount(1, $results->toArray());
        $this->assertSame(7, $results->totalElements());
        $this->assertSame(3, $results->totalPages(3));
    }

    /**
     * Test facet branches accept traversable docs and count branches.
     *
     * @return void
     */
    public function testFacetBranchesWithTraversableBranches(): void
    {
        $results = new ResultSet([
            [
                'docs' => new BSONArray([['n' => 1]]),
                'count' => new BSONArray([['totalElements' => 1]]),
            ],
        ]);

        $this->assertSame(1, $results->totalElements());
        $this->assertSame(1, $results->totalPages(1));
    }

    /**
     * Test non-array facet branches throw.
     *
     * @return void
     */
    public function testFacetBranchesWithNonArrayBranchesThrow(): void
    {
        $results = new ResultSet([['docs' => 'nope', 'count' => []]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Application not possible, use the GetResult method.');

        $results->totalElements();
    }

    /**
     * Test row normalization across BSON, entity, traversable, and scalar shapes.
     *
     * @return void
     */
    public function testNormalizeRowVariants(): void
    {
        $this->assertSame(['a' => 1], ResultSet::normalizeRow(['a' => 1]));
        $this->assertSame(['a' => 1], ResultSet::normalizeRow(new BSONDocument(['a' => 1])));
        $this->assertSame([['a' => 1]], ResultSet::normalizeRow(new BSONArray([['a' => 1]])));
        $this->assertSame(
            ['a' => 1],
            ResultSet::normalizeRow(new ArrayIterator(['a' => 1])),
        );
        $this->assertSame(['a' => 1], ResultSet::normalizeRow((object)['a' => 1]));
        $this->assertSame([], ResultSet::normalizeRow('scalar'));
        $this->assertSame([], ResultSet::normalizeRow(null));
    }

    /**
     * Test entities normalize through toArray().
     *
     * @return void
     */
    public function testNormalizeRowEntity(): void
    {
        $entity = new Entity(['a' => 1], ['markNew' => false]);

        $this->assertSame(['a' => 1], ResultSet::normalizeRow($entity));
    }
}
