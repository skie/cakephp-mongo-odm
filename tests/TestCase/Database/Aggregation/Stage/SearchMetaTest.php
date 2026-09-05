<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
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
}
