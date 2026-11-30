<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\SearchMetaHelper;
use Crustum\Mongo\Database\Aggregation\SearchSpec;
use Crustum\Mongo\Database\Aggregation\Stage\SearchMeta;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for SearchMeta aggregation stage
 */
#[CoversClass(SearchMeta::class)]
#[CoversClass(SearchMetaHelper::class)]
class SearchMetaTest extends TestCase
{
    /**
     * Test basic searchMeta stage
     */
    public function testBasicSearchMeta(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(['facet' => ['facets' => ['typeFacet' => ['type' => 'string', 'path' => 'type']]]]);

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$searchMeta', $pipeline[0]);
        $this->assertArrayHasKey('facet', $pipeline[0]['$searchMeta']);
    }

    /**
     * Test searchMeta with index
     */
    public function testSearchMetaWithIndex(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(['count' => ['type' => 'total']])->index('default');

        $pipeline = $builder->getPipeline();
        $searchMetaExpr = $pipeline[0]['$searchMeta'];
        $this->assertEquals('default', $searchMetaExpr['index']);
        $this->assertSame(['type' => 'total'], $searchMetaExpr['count']);
    }

    /**
     * Test searchMeta stage directly
     */
    public function testSearchMetaStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new SearchMeta($builder, ['count' => ['type' => 'total']]);
        $stage->index('default');

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$searchMeta', $expression);
        $this->assertEquals('default', $expression['$searchMeta']['index']);
        $this->assertSame(['type' => 'total'], $expression['$searchMeta']['count']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new SearchMeta($builder, []);
        $this->assertSame($stage, $stage->index('default'));
    }

    /**
     * Test facet collector built with SearchMetaHelper.
     */
    public function testFacetHelper(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::facet(
            ['typeFacet' => SearchMetaHelper::stringFacet('type', 5)],
            SearchSpec::text('mongo', 'title'),
        ));

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame(
            ['type' => 'string', 'path' => 'type', 'numBuckets' => 5],
            $metaExpr['facet']['facets']['typeFacet'],
        );
        $this->assertSame(['query' => 'mongo', 'path' => 'title'], $metaExpr['facet']['operator']['text']);
    }

    /**
     * Test number facet and count collectors combined.
     */
    public function testNumberFacetWithCount(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::combine(
            SearchMetaHelper::facet(
                ['priceFacet' => SearchMetaHelper::numberFacet('price', [0, 100], 'other')],
            ),
            SearchMetaHelper::count('lowerBound', 1000),
        ));

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame(
            ['type' => 'number', 'path' => 'price', 'boundaries' => [0, 100], 'default' => 'other'],
            $metaExpr['facet']['facets']['priceFacet'],
        );
        $this->assertSame(['type' => 'lowerBound', 'threshold' => 1000], $metaExpr['count']);
    }

    /**
     * Test facet collector with empty facets and a queryString operator.
     */
    public function testFacetWithEmptyFacets(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::facet(
            [],
            ['queryString' => ['query' => 'test', 'defaultPath' => '']],
        ));

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame([], $metaExpr['facet']['facets']);
        $this->assertSame(
            ['query' => 'test', 'defaultPath' => ''],
            $metaExpr['facet']['operator']['queryString'],
        );
    }

    /**
     * Test facet collector with several facet definitions in one call.
     */
    public function testFacetWithSeveralFacets(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::facet(
            [
                'typeFacet' => SearchMetaHelper::stringFacet('type'),
                'priceFacet' => SearchMetaHelper::numberFacet('price', [0, 100]),
            ],
            SearchSpec::text('mongo', 'title'),
        ));

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertCount(2, $metaExpr['facet']['facets']);
        $this->assertSame(
            ['type' => 'string', 'path' => 'type'],
            $metaExpr['facet']['facets']['typeFacet'],
        );
        $this->assertSame(
            ['type' => 'number', 'path' => 'price', 'boundaries' => [0, 100]],
            $metaExpr['facet']['facets']['priceFacet'],
        );
    }

    /**
     * Test facet collector with a near operator and an index.
     */
    public function testFacetWithNearOperatorAndIndex(): void
    {
        $origin = new DateTimeImmutable('2011-09-01T00:00:00+00:00');

        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::facet(
            ['test' => SearchMetaHelper::numberFacet('released', [0, 100])],
            ['near' => ['path' => 'released', 'origin' => $origin, 'pivot' => 7776000000]],
        ))->index('index');

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame('index', $metaExpr['index']);
        $this->assertSame($origin, $metaExpr['facet']['operator']['near']['origin']);
        $this->assertSame(
            ['type' => 'number', 'path' => 'released', 'boundaries' => [0, 100]],
            $metaExpr['facet']['facets']['test'],
        );
    }

    /**
     * Test facet collector without an operator omits the operator key.
     */
    public function testFacetWithoutOperator(): void
    {
        $spec = SearchMetaHelper::facet(['typeFacet' => SearchMetaHelper::stringFacet('type')]);

        $this->assertArrayNotHasKey('operator', $spec['facet']);
        $this->assertSame(
            ['type' => 'string', 'path' => 'type'],
            $spec['facet']['facets']['typeFacet'],
        );
    }

    /**
     * Test string facet with the documented bucket limit.
     */
    public function testStringFacetWithMaxBuckets(): void
    {
        $facet = SearchMetaHelper::stringFacet('type', 1000);

        $this->assertSame(['type' => 'string', 'path' => 'type', 'numBuckets' => 1000], $facet);
    }

    /**
     * Test string facet without buckets omits the key.
     */
    public function testStringFacetWithoutBuckets(): void
    {
        $facet = SearchMetaHelper::stringFacet('type');

        $this->assertArrayNotHasKey('numBuckets', $facet);
    }

    /**
     * Test number facet without a default bucket omits the key.
     */
    public function testNumberFacetWithoutDefault(): void
    {
        $facet = SearchMetaHelper::numberFacet('released', [0, 100]);

        $this->assertSame(
            ['type' => 'number', 'path' => 'released', 'boundaries' => [0, 100]],
            $facet,
        );
    }

    /**
     * Test number facet with float boundaries.
     */
    public function testNumberFacetWithFloatBoundaries(): void
    {
        $facet = SearchMetaHelper::numberFacet('price', [0.5, 10.25, 100.75], 'other');

        $this->assertSame([0.5, 10.25, 100.75], $facet['boundaries']);
        $this->assertSame('other', $facet['default']);
    }

    /**
     * Test date facet definition.
     */
    public function testDateFacet(): void
    {
        $facet = SearchMetaHelper::dateFacet('d', [0, 100]);

        $this->assertSame(['type' => 'date', 'path' => 'd', 'boundaries' => [0, 100]], $facet);
    }

    /**
     * Test date facet with date boundaries and a default bucket.
     */
    public function testDateFacetWithDatesAndDefault(): void
    {
        $start = new DateTimeImmutable('2011-09-01T00:00:00+00:00');
        $end = new DateTimeImmutable('2012-09-01T00:00:00+00:00');

        $facet = SearchMetaHelper::dateFacet('released', [$start, $end], 'other');

        $this->assertSame('date', $facet['type']);
        $this->assertSame('released', $facet['path']);
        $this->assertSame([$start, $end], $facet['boundaries']);
        $this->assertSame('other', $facet['default']);
    }

    /**
     * Test date facet flows through the searchMeta entry point.
     */
    public function testDateFacetThroughStage(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::facet(
            ['dateFacet' => SearchMetaHelper::dateFacet('released', [0, 100])],
        ));

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame(
            ['type' => 'date', 'path' => 'released', 'boundaries' => [0, 100]],
            $metaExpr['facet']['facets']['dateFacet'],
        );
    }

    /**
     * Test default count collector.
     */
    public function testDefaultCount(): void
    {
        $this->assertSame(['count' => ['type' => 'lowerBound']], SearchMetaHelper::count());
    }

    /**
     * Test total count collector without a threshold.
     */
    public function testTotalCount(): void
    {
        $spec = SearchMetaHelper::count('total');

        $this->assertSame(['type' => 'total'], $spec['count']);
        $this->assertArrayNotHasKey('threshold', $spec['count']);
    }

    /**
     * Test count collector passes a threshold through even for total counts.
     */
    public function testTotalCountWithThresholdPassesThrough(): void
    {
        $spec = SearchMetaHelper::count('total', 5);

        $this->assertSame(['type' => 'total', 'threshold' => 5], $spec['count']);
    }

    /**
     * Test combine with a single collector.
     */
    public function testCombineSingleCollector(): void
    {
        $combined = SearchMetaHelper::combine(SearchMetaHelper::count('total'));

        $this->assertSame(['count' => ['type' => 'total']], $combined);
    }

    /**
     * Test combine with three collectors keeps the last facet spec.
     */
    public function testCombineThreeCollectors(): void
    {
        $combined = SearchMetaHelper::combine(
            SearchMetaHelper::facet(['typeFacet' => SearchMetaHelper::stringFacet('type')]),
            SearchMetaHelper::facet(['priceFacet' => SearchMetaHelper::numberFacet('price', [0, 100])]),
            SearchMetaHelper::count('total'),
        );

        $this->assertArrayHasKey('facet', $combined);
        $this->assertArrayHasKey('count', $combined);
        $this->assertSame(
            ['priceFacet' => ['type' => 'number', 'path' => 'price', 'boundaries' => [0, 100]]],
            $combined['facet']['facets'],
        );
    }

    /**
     * Test combine with conflicting keys keeps the last collector.
     */
    public function testCombineConflictKeepsLast(): void
    {
        $combined = SearchMetaHelper::combine(
            SearchMetaHelper::count('total'),
            SearchMetaHelper::count('lowerBound', 1000),
        );

        $this->assertSame(['type' => 'lowerBound', 'threshold' => 1000], $combined['count']);
    }

    /**
     * Test combine without collectors returns an empty spec.
     */
    public function testCombineWithoutCollectors(): void
    {
        $this->assertSame([], SearchMetaHelper::combine());
    }

    /**
     * Test queryString operator passes through the searchMeta stage raw.
     */
    public function testSearchMetaWithQueryStringOperator(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta([
            'facet' => [
                'operator' => ['queryString' => ['query' => 'test', 'defaultPath' => '']],
                'facets' => [],
            ],
        ]);

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame(
            ['query' => 'test', 'defaultPath' => ''],
            $metaExpr['facet']['operator']['queryString'],
        );
    }
}
