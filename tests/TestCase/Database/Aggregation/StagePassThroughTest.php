<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStream;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStreamSplitLargeEvent;
use Crustum\Mongo\Database\Aggregation\Stage\CurrentOp;
use Crustum\Mongo\Database\Aggregation\Stage\Documents;
use Crustum\Mongo\Database\Aggregation\Stage\ListLocalSessions;
use Crustum\Mongo\Database\Aggregation\Stage\ListSampledQueries;
use Crustum\Mongo\Database\Aggregation\Stage\ListSearchIndexes;
use Crustum\Mongo\Database\Aggregation\Stage\ListSessions;
use Crustum\Mongo\Database\Aggregation\Stage\PlanCacheStats;
use Crustum\Mongo\Database\Aggregation\Stage\SearchMeta;
use Crustum\Mongo\Database\Aggregation\Stage\ShardedDataDistribution;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the Stage pass-through layer for document-source stages.
 */
#[CoversClass(AggregationBuilder::class)]
class StagePassThroughTest extends TestCase
{
    /**
     * Test documents() chains off a stage
     */
    public function testDocumentsPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->documents([['a' => 1]]);

        $this->assertInstanceOf(Documents::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertSame([['a' => 1]], $pipeline[1]['$documents']);
    }

    /**
     * Test searchMeta() chains off a stage
     */
    public function testSearchMetaPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])
            ->searchMeta(['count' => ['type' => 'total']]);

        $this->assertInstanceOf(SearchMeta::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertSame(['type' => 'total'], $pipeline[1]['$searchMeta']['count']);
    }

    /**
     * Test changeStream() chains off a stage
     */
    public function testChangeStreamPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])
            ->changeStream(['fullDocument' => 'updateLookup']);

        $this->assertInstanceOf(ChangeStream::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertSame('updateLookup', $pipeline[1]['$changeStream']['fullDocument']);
    }

    /**
     * Test currentOp() chains off a stage
     */
    public function testCurrentOpPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->currentOp(['allUsers' => true]);

        $this->assertInstanceOf(CurrentOp::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertTrue($pipeline[1]['$currentOp']['allUsers']);
    }

    /**
     * Test planCacheStats() chains off a stage
     */
    public function testPlanCacheStatsPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->planCacheStats();

        $this->assertInstanceOf(PlanCacheStats::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertArrayHasKey('$planCacheStats', $pipeline[1]);
    }

    /**
     * Test changeStreamSplitLargeEvent() chains off a stage
     */
    public function testChangeStreamSplitLargeEventPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->changeStreamSplitLargeEvent();

        $this->assertInstanceOf(ChangeStreamSplitLargeEvent::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertArrayHasKey('$changeStreamSplitLargeEvent', $pipeline[1]);
    }

    /**
     * Test listLocalSessions() chains off a stage
     */
    public function testListLocalSessionsPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->listLocalSessions(['allUsers' => true]);

        $this->assertInstanceOf(ListLocalSessions::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertTrue($pipeline[1]['$listLocalSessions']['allUsers']);
    }

    /**
     * Test listSessions() chains off a stage
     */
    public function testListSessionsPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->listSessions(['allUsers' => true]);

        $this->assertInstanceOf(ListSessions::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertTrue($pipeline[1]['$listSessions']['allUsers']);
    }

    /**
     * Test listSampledQueries() chains off a stage
     */
    public function testListSampledQueriesPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])
            ->listSampledQueries(['namespace' => 'social.post']);

        $this->assertInstanceOf(ListSampledQueries::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertSame('social.post', $pipeline[1]['$listSampledQueries']['namespace']);
    }

    /**
     * Test listSearchIndexes() chains off a stage
     */
    public function testListSearchIndexesPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->listSearchIndexes(['name' => 'default']);

        $this->assertInstanceOf(ListSearchIndexes::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertSame('default', $pipeline[1]['$listSearchIndexes']['name']);
    }

    /**
     * Test shardedDataDistribution() chains off a stage
     */
    public function testShardedDataDistributionPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->match(['status' => 'active'])->shardedDataDistribution();

        $this->assertInstanceOf(ShardedDataDistribution::class, $stage);
        $pipeline = $builder->getPipeline();
        $this->assertCount(2, $pipeline);
        $this->assertArrayHasKey('$shardedDataDistribution', $pipeline[1]);
    }
}
