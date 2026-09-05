<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\PlanCacheStats;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for PlanCacheStats aggregation stage
 */
#[CoversClass(PlanCacheStats::class)]
class PlanCacheStatsTest extends TestCase
{
    /**
     * Test basic planCacheStats stage
     */
    public function testBasicPlanCacheStats(): void
    {
        $builder = new AggregationBuilder();
        $builder->planCacheStats();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$planCacheStats', $pipeline[0]);
    }

    /**
     * Test planCacheStats stage directly
     */
    public function testPlanCacheStatsStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new PlanCacheStats($builder);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$planCacheStats', $expression);
    }
}
