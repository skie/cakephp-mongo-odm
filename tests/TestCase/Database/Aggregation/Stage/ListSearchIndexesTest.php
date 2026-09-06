<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ListSearchIndexes;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ListSearchIndexes aggregation stage
 */
#[CoversClass(ListSearchIndexes::class)]
class ListSearchIndexesTest extends TestCase
{
    /**
     * Test basic listSearchIndexes stage with empty options
     */
    public function testBasicListSearchIndexes(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSearchIndexes();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$listSearchIndexes', $pipeline[0]);
    }

    /**
     * Test listSearchIndexes with name option
     */
    public function testListSearchIndexesWithName(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSearchIndexes(['name' => 'default']);

        $pipeline = $builder->getPipeline();
        $this->assertSame('default', $pipeline[0]['$listSearchIndexes']['name']);
    }

    /**
     * Test listSearchIndexes stage directly with fluent setters
     */
    public function testListSearchIndexesStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSearchIndexes($builder);
        $stage->name('default');

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$listSearchIndexes', $expression);
        $this->assertSame('default', $expression['$listSearchIndexes']['name']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSearchIndexes($builder);
        $this->assertSame($stage, $stage->name('default'));
    }

    /**
     * Test listSearchIndexes with id option
     */
    public function testListSearchIndexesWithId(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSearchIndexes(['id' => 'abc']);

        $pipeline = $builder->getPipeline();
        $this->assertSame('abc', $pipeline[0]['$listSearchIndexes']['id']);
    }

    /**
     * Test listSearchIndexes stage directly with id setter
     */
    public function testListSearchIndexesStageDirectWithId(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSearchIndexes($builder);
        $stage->id('abc');

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$listSearchIndexes', $expression);
        $this->assertSame('abc', $expression['$listSearchIndexes']['id']);
        $this->assertSame($stage, $stage->id('abc'));
    }
}
