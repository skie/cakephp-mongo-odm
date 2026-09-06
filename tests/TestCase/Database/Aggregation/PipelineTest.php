<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Pipeline;
use Crustum\Mongo\Database\Aggregation\PipelineException;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStream;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStreamSplitLargeEvent;
use Crustum\Mongo\Database\Aggregation\Stage\Count;
use Crustum\Mongo\Database\Aggregation\Stage\Group;
use Crustum\Mongo\Database\Aggregation\Stage\MatchStage;
use Crustum\Mongo\Database\Aggregation\Stage\Out;
use Crustum\Mongo\Database\Aggregation\Stage\RawStage;
use Crustum\Mongo\Database\Aggregation\Stage\Sort;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for Pipeline
 */
#[CoversClass(Pipeline::class)]
class PipelineTest extends TestCase
{
    /**
     * Test addStage appends and returns the stage.
     *
     * @return void
     */
    public function testAddStageReturnsStage(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $stage = $pipeline->addStage(new MatchStage($builder, ['status' => 'active']));

        $this->assertInstanceOf(MatchStage::class, $stage);
        $this->assertSame($stage, $pipeline->getStages()[0]);
    }

    /**
     * Test getStages returns the ordered stage list.
     *
     * @return void
     */
    public function testGetStagesPreservesOrder(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();

        $first = $pipeline->addStage(new MatchStage($builder, ['status' => 'active']));
        $second = $pipeline->addStage(new Group($builder, ['_id' => '$category']));

        $this->assertSame([$first, $second], $pipeline->getStages());
    }

    /**
     * Test compile is the single canonical compile loop.
     *
     * @return void
     */
    public function testCompile(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new MatchStage($builder, ['status' => 'active']));
        $pipeline->addStage(new Group($builder, ['_id' => '$category']));

        $this->assertSame(
            [
                ['$match' => ['status' => 'active']],
                ['$group' => ['_id' => '$category']],
            ],
            $pipeline->compile(),
        );
    }

    /**
     * Test compile rejects an unknown stage name with the stage index.
     *
     * @return void
     */
    public function testCompileRejectsUnknownStage(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(RawStage::fromWire($builder, ['$nope' => ['x' => 1]]));

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('Stage #0');
        $this->expectExceptionMessage('Unexpected stage name');

        $pipeline->compile();
    }

    /**
     * Test compile rejects a duplicated non-duplicable stage.
     *
     * @return void
     */
    public function testCompileRejectsDuplicateOutStage(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new Out($builder, 'first'));
        $pipeline->addStage(new Out($builder, 'second'));

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('Stage #1');
        $this->expectExceptionMessage('$out');

        $pipeline->compile();
    }

    /**
     * Test compile rejects a duplicated $changeStreamSplitLargeEvent stage.
     *
     * @return void
     */
    public function testCompileRejectsDuplicateChangeStreamSplitLargeEventStage(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new ChangeStreamSplitLargeEvent($builder));
        $pipeline->addStage(new ChangeStreamSplitLargeEvent($builder));

        try {
            $pipeline->compile();
            $this->fail('Expected PipelineException was not thrown.');
        } catch (PipelineException $pipelineException) {
            $this->assertStringContainsString('Stage #1', $pipelineException->getMessage());
            $this->assertStringContainsString('$changeStreamSplitLargeEvent', $pipelineException->getMessage());
        }
    }

    /**
     * Test compile rejects a duplicated $changeStream stage.
     *
     * @return void
     */
    public function testCompileRejectsDuplicateChangeStreamStage(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new ChangeStream($builder));
        $pipeline->addStage(new ChangeStream($builder));

        try {
            $pipeline->compile();
            $this->fail('Expected PipelineException was not thrown.');
        } catch (PipelineException $pipelineException) {
            $this->assertStringContainsString('Stage #1', $pipelineException->getMessage());
            $this->assertStringContainsString('$changeStream', $pipelineException->getMessage());
        }
    }

    /**
     * Test compile rejects an empty `$match` specification.
     *
     * @return void
     */
    public function testCompileRejectsEmptyMatch(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new MatchStage($builder, []));

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('Stage #0');
        $this->expectExceptionMessage('$match');

        $pipeline->compile();
    }

    /**
     * Test compile rejects an empty `$sort` specification.
     *
     * @return void
     */
    public function testCompileRejectsEmptySort(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new Sort($builder, []));

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('Stage #0');
        $this->expectExceptionMessage('$sort');

        $pipeline->compile();
    }

    /**
     * Test compile rejects a `$count` field name starting with `$`.
     *
     * @return void
     */
    public function testCompileRejectsInvalidCountField(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new Count($builder, '$total'));

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('Stage #0');
        $this->expectExceptionMessage('$count');

        $pipeline->compile();
    }

    /**
     * Test compile aggregates every stage failure into one exception.
     *
     * @return void
     */
    public function testCompileAggregatesMultipleErrors(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(new MatchStage($builder, []));
        $pipeline->addStage(RawStage::fromWire($builder, ['$nope' => ['x' => 1]]));

        try {
            $pipeline->compile();
            $this->fail('Expected PipelineException was not thrown.');
        } catch (PipelineException $pipelineException) {
            $this->assertStringContainsString('Stage #0', $pipelineException->getMessage());
            $this->assertStringContainsString('Stage #1', $pipelineException->getMessage());
        }
    }

    /**
     * Test a raw stage bypasses payload checks but not the name check.
     *
     * @return void
     */
    public function testRawStageBypassesPayloadValidation(): void
    {
        $pipeline = new Pipeline();
        $builder = new AggregationBuilder();
        $pipeline->addStage(RawStage::fromWire($builder, ['$match' => []]));

        $this->assertSame([['$match' => []]], $pipeline->compile());
    }
}
