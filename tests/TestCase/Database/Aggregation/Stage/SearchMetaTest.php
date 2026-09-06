<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\SearchMetaHelper;
use Crustum\Mongo\Database\Aggregation\SearchSpec;
use Crustum\Mongo\Database\Aggregation\Stage\SearchMeta;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for SearchMeta aggregation stage
 */
#[CoversClass(SearchMeta::class)]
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
}
