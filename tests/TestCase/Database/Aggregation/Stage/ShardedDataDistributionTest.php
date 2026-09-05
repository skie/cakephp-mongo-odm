<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ShardedDataDistribution;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ShardedDataDistribution aggregation stage
 */
#[CoversClass(ShardedDataDistribution::class)]
class ShardedDataDistributionTest extends TestCase
{
    /**
     * Test basic shardedDataDistribution stage
     */
    public function testBasicShardedDataDistribution(): void
    {
        $builder = new AggregationBuilder();
        $builder->shardedDataDistribution();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$shardedDataDistribution', $pipeline[0]);
    }

    /**
     * Test shardedDataDistribution stage directly
     */
    public function testShardedDataDistributionStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ShardedDataDistribution($builder);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$shardedDataDistribution', $expression);
    }
}
