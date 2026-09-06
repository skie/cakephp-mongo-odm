<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ListSampledQueries;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ListSampledQueries aggregation stage
 */
#[CoversClass(ListSampledQueries::class)]
class ListSampledQueriesTest extends TestCase
{
    /**
     * Test basic listSampledQueries stage with empty options
     */
    public function testBasicListSampledQueries(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSampledQueries();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$listSampledQueries', $pipeline[0]);
    }

    /**
     * Test listSampledQueries with namespace option
     */
    public function testListSampledQueriesWithNamespace(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSampledQueries(['namespace' => 'social.post']);

        $pipeline = $builder->getPipeline();
        $this->assertSame('social.post', $pipeline[0]['$listSampledQueries']['namespace']);
    }

    /**
     * Test listSampledQueries stage directly with fluent setter
     */
    public function testListSampledQueriesStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSampledQueries($builder);
        $stage->namespace('social.post');

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$listSampledQueries', $expression);
        $this->assertSame('social.post', $expression['$listSampledQueries']['namespace']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSampledQueries($builder);
        $this->assertSame($stage, $stage->namespace('social.post'));
    }

    /**
     * Test empty listSampledQueries compiles to an empty object
     */
    public function testEmptyExpressionIsEmptyObject(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSampledQueries($builder);

        $expression = $stage->getExpression();
        $this->assertEquals((object)[], $expression['$listSampledQueries']);
    }
}
