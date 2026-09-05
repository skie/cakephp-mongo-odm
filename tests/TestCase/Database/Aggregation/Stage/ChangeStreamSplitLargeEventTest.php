<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStreamSplitLargeEvent;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ChangeStreamSplitLargeEvent aggregation stage
 */
#[CoversClass(ChangeStreamSplitLargeEvent::class)]
class ChangeStreamSplitLargeEventTest extends TestCase
{
    /**
     * Test basic changeStreamSplitLargeEvent stage
     */
    public function testBasicChangeStreamSplitLargeEvent(): void
    {
        $builder = new AggregationBuilder();
        $builder->changeStreamSplitLargeEvent();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$changeStreamSplitLargeEvent', $pipeline[0]);
    }

    /**
     * Test changeStreamSplitLargeEvent stage directly
     */
    public function testChangeStreamSplitLargeEventStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStreamSplitLargeEvent($builder);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$changeStreamSplitLargeEvent', $expression);
    }
}
