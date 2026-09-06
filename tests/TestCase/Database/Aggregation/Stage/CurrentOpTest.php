<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\CurrentOp;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for CurrentOp aggregation stage
 */
#[CoversClass(CurrentOp::class)]
class CurrentOpTest extends TestCase
{
    /**
     * Test basic currentOp stage with empty options
     */
    public function testBasicCurrentOp(): void
    {
        $builder = new AggregationBuilder();
        $builder->currentOp();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$currentOp', $pipeline[0]);
    }

    /**
     * Test currentOp with options
     */
    public function testCurrentOpWithOptions(): void
    {
        $builder = new AggregationBuilder();
        $builder->currentOp(['allUsers' => true, 'idleConnections' => true]);

        $pipeline = $builder->getPipeline();
        $this->assertTrue($pipeline[0]['$currentOp']['allUsers']);
        $this->assertTrue($pipeline[0]['$currentOp']['idleConnections']);
    }

    /**
     * Test currentOp stage directly with fluent setters
     */
    public function testCurrentOpStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $stage->allUsers()->localOps();

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$currentOp', $expression);
        $this->assertTrue($expression['$currentOp']['allUsers']);
        $this->assertTrue($expression['$currentOp']['localOps']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $this->assertSame($stage, $stage->allUsers());
    }

    /**
     * Test idle setters write their values to the payload
     */
    public function testIdleSetters(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $stage->idleConnections()->idleCursors()->idleSessions(false);

        $expression = $stage->getExpression();
        $this->assertTrue($expression['$currentOp']['idleConnections']);
        $this->assertTrue($expression['$currentOp']['idleCursors']);
        $this->assertFalse($expression['$currentOp']['idleSessions']);
    }

    /**
     * Test backtrace setter writes its value to the payload
     */
    public function testBacktraceSetter(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $stage->backtrace();

        $expression = $stage->getExpression();
        $this->assertTrue($expression['$currentOp']['backtrace']);
    }

    /**
     * Test backtrace setter accepts an explicit false
     */
    public function testBacktraceSetterFalse(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $stage->backtrace(false);

        $expression = $stage->getExpression();
        $this->assertFalse($expression['$currentOp']['backtrace']);
    }

    /**
     * Test option() passes arbitrary options through
     */
    public function testOptionPassThrough(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);
        $stage->option('backtrace', true)->option('localOps', true);

        $expression = $stage->getExpression();
        $this->assertTrue($expression['$currentOp']['backtrace']);
        $this->assertTrue($expression['$currentOp']['localOps']);
    }

    /**
     * Test empty currentOp compiles to an empty object
     */
    public function testEmptyExpressionIsEmptyObject(): void
    {
        $builder = new AggregationBuilder();
        $stage = new CurrentOp($builder);

        $expression = $stage->getExpression();
        $this->assertEquals((object)[], $expression['$currentOp']);
    }
}
