<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\GeospatialExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the GeospatialExpression class.
 */
#[CoversClass(GeospatialExpression::class)]
class GeospatialExpressionTest extends TestCase
{
    /**
     * Test a `$near` expression compiles with distance options.
     *
     * @return void
     */
    public function testNearWithDistances(): void
    {
        $expression = new GeospatialExpression(
            'location',
            ['type' => 'Point', 'coordinates' => [50.0, 30.0]],
            '$near',
            ['maxDistance' => 1000, 'minDistance' => 10],
        );

        $this->assertSame([
            'location' => [
                '$near' => [
                    '$geometry' => ['type' => 'Point', 'coordinates' => [50.0, 30.0]],
                    '$maxDistance' => 1000,
                    '$minDistance' => 10,
                ],
            ],
        ], $expression->getConditions());
    }

    /**
     * Test a `$near` expression without distance options.
     *
     * @return void
     */
    public function testNearWithoutDistances(): void
    {
        $expression = new GeospatialExpression(
            'location',
            ['type' => 'Point', 'coordinates' => [50.0, 30.0]],
            '$near',
        );

        $conditions = $expression->getConditions();
        $this->assertArrayNotHasKey('$maxDistance', $conditions['location']['$near']);
        $this->assertArrayNotHasKey('$minDistance', $conditions['location']['$near']);
    }

    /**
     * Test a non-`$near` operator ignores distance options.
     *
     * @return void
     */
    public function testNonNearIgnoresDistances(): void
    {
        $expression = new GeospatialExpression(
            'location',
            ['type' => 'Polygon', 'coordinates' => []],
            '$geoWithin',
            ['maxDistance' => 1000],
        );

        $this->assertSame([
            'location' => [
                '$geoWithin' => [
                    '$geometry' => ['type' => 'Polygon', 'coordinates' => []],
                ],
            ],
        ], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new GeospatialExpression('location', ['type' => 'Point', 'coordinates' => [1, 2]], '$near');

        $this->assertSame(
            json_encode($expression->getConditions()),
            $expression->sql(new ValueBinder()),
        );
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $expression = new GeospatialExpression('location', [], '$near');

        $this->assertInstanceOf(MongoExpressionInterface::class, $expression);
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new GeospatialExpression('location', [], '$near');

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertInstanceOf(GeospatialExpression::class, $visited[0]);
    }
}
