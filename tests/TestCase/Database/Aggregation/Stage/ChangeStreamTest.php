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

    /**
     * Test allChangesForCluster value lands in the payload
     */
    public function testAllChangesForClusterValue(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);
        $stage->allChangesForCluster();

        $expression = $stage->getExpression();
        $this->assertTrue($expression['$changeStream']['allChangesForCluster']);
    }

    /**
     * Test fullDocumentBeforeChange setter
     */
    public function testFullDocumentBeforeChangeSetter(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);
        $stage->fullDocumentBeforeChange(ChangeStream::FULL_DOCUMENT_BEFORE_CHANGE_WHEN_AVAILABLE);

        $expression = $stage->getExpression();
        $this->assertSame('whenAvailable', $expression['$changeStream']['fullDocumentBeforeChange']);
    }

    /**
     * Test fullDocument constants map to the payload values
     *
     * @return void
     */
    public function testFullDocumentConstants(): void
    {
        $cases = [
            [ChangeStream::FULL_DOCUMENT_DEFAULT, 'default'],
            [ChangeStream::FULL_DOCUMENT_REQUIRED, 'required'],
            [ChangeStream::FULL_DOCUMENT_UPDATE_LOOKUP, 'updateLookup'],
            [ChangeStream::FULL_DOCUMENT_WHEN_AVAILABLE, 'whenAvailable'],
        ];

        foreach ($cases as [$constant, $expected]) {
            $builder = new AggregationBuilder();
            $stage = new ChangeStream($builder);
            $stage->fullDocument($constant);

            $expression = $stage->getExpression();
            $this->assertSame($expected, $expression['$changeStream']['fullDocument']);
        }
    }

    /**
     * Test fullDocumentBeforeChange constants map to the payload values
     *
     * @return void
     */
    public function testFullDocumentBeforeChangeConstants(): void
    {
        $cases = [
            [ChangeStream::FULL_DOCUMENT_BEFORE_CHANGE_OFF, 'off'],
            [ChangeStream::FULL_DOCUMENT_BEFORE_CHANGE_WHEN_AVAILABLE, 'whenAvailable'],
            [ChangeStream::FULL_DOCUMENT_BEFORE_CHANGE_REQUIRED, 'required'],
        ];

        foreach ($cases as [$constant, $expected]) {
            $builder = new AggregationBuilder();
            $stage = new ChangeStream($builder);
            $stage->fullDocumentBeforeChange($constant);

            $expression = $stage->getExpression();
            $this->assertSame($expected, $expression['$changeStream']['fullDocumentBeforeChange']);
        }
    }

    /**
     * Test option() passes resume-style options through
     */
    public function testOptionPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);
        $stage->option('resumeAfter', 2)
            ->option('startAfter', true)
            ->option('startAtOperationTime', 123456789);

        $expression = $stage->getExpression();
        $this->assertSame(2, $expression['$changeStream']['resumeAfter']);
        $this->assertTrue($expression['$changeStream']['startAfter']);
        $this->assertSame(123456789, $expression['$changeStream']['startAtOperationTime']);
    }

    /**
     * Test empty changeStream compiles to an empty object
     */
    public function testEmptyExpressionIsEmptyObject(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ChangeStream($builder);

        $expression = $stage->getExpression();
        $this->assertEquals((object)[], $expression['$changeStream']);
    }
}
