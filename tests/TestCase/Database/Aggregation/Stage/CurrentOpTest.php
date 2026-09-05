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
}
