<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ChangeStream;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ChangeStream aggregation stage
 */
#[CoversClass(ChangeStream::class)]
class ChangeStreamTest extends TestCase
{
    /**
     * Test basic changeStream stage with empty options
     */
    public function testBasicChangeStream(): void
    {
        $builder = new AggregationBuilder();
        $builder->changeStream();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$changeStream', $pipeline[0]);
    }

    /**
     * Test changeStream with options
     */
    public function testChangeStreamWithOptions(): void
    {
        $builder = new AggregationBuilder();
        $builder->changeStream(['fullDocument' => 'updateLookup']);

        $pipeline = $builder->getPipeline();
        $this->assertSame('updateLookup', $pipeline[0]['$changeStream']['fullDocument']);
    }

    /**
     * Test changeStream stage directly with fluent setters
     */
    public function testChangeStreamStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);
        $stage->fullDocument(ChangeStream::FULL_DOCUMENT_UPDATE_LOOKUP)
            ->showExpandedEvents();

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$changeStream', $expression);
        $this->assertSame('updateLookup', $expression['$changeStream']['fullDocument']);
        $this->assertTrue($expression['$changeStream']['showExpandedEvents']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);
        $this->assertSame($stage, $stage->allChangesForCluster());
    }
}
