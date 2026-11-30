<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\GeoNear;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for GeoNear aggregation stage
 *
 * @inspired-by \Doctrine\ODM\MongoDB\Tests\Aggregation\Stage\GeoNearTest
 */
#[CoversClass(GeoNear::class)]
class GeoNearTest extends TestCase
{
    /**
     * Test basic geoNear stage
     */
    public function testBasicGeoNear(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance');

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$geoNear', $pipeline[0]);

        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertEquals([40.7128, -74.0060], $geoNearExpr['near']);
        $this->assertEquals('distance', $geoNearExpr['distanceField']);
    }

    /**
     * Test geoNear with spherical
     */
    public function testGeoNearWithSpherical(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->spherical(true);

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertTrue($geoNearExpr['spherical']);
    }

    /**
     * Test geoNear with maxDistance
     */
    public function testGeoNearWithMaxDistance(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->maxDistance(5000);

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertEquals(5000, $geoNearExpr['maxDistance']);
    }

    /**
     * Test geoNear with query
     */
    public function testGeoNearWithQuery(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->query(['status' => 'active']);

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertArrayHasKey('query', $geoNearExpr);
        $this->assertEquals(['status' => 'active'], $geoNearExpr['query']);
    }

    /**
     * Test geoNear stage directly
     */
    public function testGeoNearStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new GeoNear($builder, [40.7128, -74.0060], 'distance');
        $stage->spherical(true)
            ->maxDistance(5000)
            ->minDistance(100);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$geoNear', $expression);
        $geoNearExpr = $expression['$geoNear'];
        $this->assertTrue($geoNearExpr['spherical']);
        $this->assertEquals(5000, $geoNearExpr['maxDistance']);
        $this->assertEquals(100, $geoNearExpr['minDistance']);
    }

    /**
     * Test geoNear with minDistance
     */
    public function testGeoNearWithMinDistance(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->minDistance(100);

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertEquals(100, $geoNearExpr['minDistance']);
    }

    /**
     * Test geoNear with distanceMultiplier
     */
    public function testGeoNearWithDistanceMultiplier(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->distanceMultiplier(2.5);

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertEquals(2.5, $geoNearExpr['distanceMultiplier']);
    }

    /**
     * Test geoNear with includeLocs enabled and disabled
     */
    public function testGeoNearWithIncludeLocs(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->includeLocs();

        $pipeline = $builder->getPipeline();
        $this->assertTrue($pipeline[0]['$geoNear']['includeLocs']);

        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->includeLocs(false);

        $pipeline = $builder->getPipeline();
        $this->assertFalse($pipeline[0]['$geoNear']['includeLocs']);
    }

    /**
     * Test geoNear with uniqueDocs enabled and disabled
     */
    public function testGeoNearWithUniqueDocs(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->uniqueDocs();

        $pipeline = $builder->getPipeline();
        $this->assertTrue($pipeline[0]['$geoNear']['uniqueDocs']);

        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->uniqueDocs(false);

        $pipeline = $builder->getPipeline();
        $this->assertFalse($pipeline[0]['$geoNear']['uniqueDocs']);
    }

    /**
     * Test geoNear with key
     */
    public function testGeoNearWithKey(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance')
            ->key('location');

        $pipeline = $builder->getPipeline();
        $this->assertEquals('location', $pipeline[0]['$geoNear']['key']);
    }

    /**
     * Test geoNear with every option at once
     */
    public function testGeoNearWithAllOptions(): void
    {
        $builder = new AggregationBuilder();
        $stage = new GeoNear($builder, [40.7128, -74.0060], 'distance');
        $stage->spherical(false)
            ->maxDistance(5000)
            ->minDistance(100)
            ->query(['status' => 'active'])
            ->distanceMultiplier(2.5)
            ->includeLocs(true)
            ->uniqueDocs(true)
            ->key('location');

        $this->assertEquals(
            [
                '$geoNear' => [
                    'near' => [40.7128, -74.0060],
                    'distanceField' => 'distance',
                    'spherical' => false,
                    'maxDistance' => 5000,
                    'minDistance' => 100,
                    'query' => ['status' => 'active'],
                    'distanceMultiplier' => 2.5,
                    'includeLocs' => true,
                    'uniqueDocs' => true,
                    'key' => 'location',
                ],
            ],
            $stage->getExpression(),
        );
    }

    /**
     * Test unset options are omitted from the expression
     */
    public function testGeoNearOmitsUnsetOptions(): void
    {
        $builder = new AggregationBuilder();
        $builder->geoNear([40.7128, -74.0060], 'distance');

        $pipeline = $builder->getPipeline();
        $geoNearExpr = $pipeline[0]['$geoNear'];
        $this->assertArrayNotHasKey('spherical', $geoNearExpr);
        $this->assertArrayNotHasKey('maxDistance', $geoNearExpr);
        $this->assertArrayNotHasKey('minDistance', $geoNearExpr);
        $this->assertArrayNotHasKey('query', $geoNearExpr);
        $this->assertArrayNotHasKey('distanceMultiplier', $geoNearExpr);
        $this->assertArrayNotHasKey('includeLocs', $geoNearExpr);
        $this->assertArrayNotHasKey('uniqueDocs', $geoNearExpr);
        $this->assertArrayNotHasKey('key', $geoNearExpr);
    }
}
