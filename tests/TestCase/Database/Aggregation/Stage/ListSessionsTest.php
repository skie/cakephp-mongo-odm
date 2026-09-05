<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ListSessions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ListSessions aggregation stage
 */
#[CoversClass(ListSessions::class)]
class ListSessionsTest extends TestCase
{
    /**
     * Test basic listSessions stage with empty options
     */
    public function testBasicListSessions(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSessions();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$listSessions', $pipeline[0]);
    }

    /**
     * Test listSessions with allUsers option
     */
    public function testListSessionsWithAllUsers(): void
    {
        $builder = new AggregationBuilder();
        $builder->listSessions(['allUsers' => true]);

        $pipeline = $builder->getPipeline();
        $this->assertTrue($pipeline[0]['$listSessions']['allUsers']);
    }

    /**
     * Test listSessions stage directly with fluent setters
     */
    public function testListSessionsStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSessions($builder);
        $stage->users([['user' => 'app', 'db' => 'admin']]);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$listSessions', $expression);
        $this->assertSame([['user' => 'app', 'db' => 'admin']], $expression['$listSessions']['users']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListSessions($builder);
        $this->assertSame($stage, $stage->allUsers());
    }
}
