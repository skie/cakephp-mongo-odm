<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\ListLocalSessions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for ListLocalSessions aggregation stage
 */
#[CoversClass(ListLocalSessions::class)]
class ListLocalSessionsTest extends TestCase
{
    /**
     * Test basic listLocalSessions stage with empty options
     */
    public function testBasicListLocalSessions(): void
    {
        $builder = new AggregationBuilder();
        $builder->listLocalSessions();

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$listLocalSessions', $pipeline[0]);
    }

    /**
     * Test listLocalSessions with allUsers option
     */
    public function testListLocalSessionsWithAllUsers(): void
    {
        $builder = new AggregationBuilder();
        $builder->listLocalSessions(['allUsers' => true]);

        $pipeline = $builder->getPipeline();
        $this->assertTrue($pipeline[0]['$listLocalSessions']['allUsers']);
    }

    /**
     * Test listLocalSessions stage directly with fluent setters
     */
    public function testListLocalSessionsStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListLocalSessions($builder);
        $stage->users([['user' => 'app', 'db' => 'admin']]);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$listLocalSessions', $expression);
        $this->assertSame([['user' => 'app', 'db' => 'admin']], $expression['$listLocalSessions']['users']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListLocalSessions($builder);
        $this->assertSame($stage, $stage->allUsers());
    }

    /**
     * Test listLocalSessions with users passed through the constructor options
     */
    public function testListLocalSessionsWithUsersOption(): void
    {
        $builder = new AggregationBuilder();
        $builder->listLocalSessions(['users' => [['user' => 'app', 'db' => 'admin']]]);

        $pipeline = $builder->getPipeline();
        $this->assertSame(
            [['user' => 'app', 'db' => 'admin']],
            $pipeline[0]['$listLocalSessions']['users'],
        );
    }

    /**
     * Test empty listLocalSessions compiles to an empty object
     */
    public function testEmptyExpressionIsEmptyObject(): void
    {
        $builder = new AggregationBuilder();
        $stage = new ListLocalSessions($builder);

        $expression = $stage->getExpression();
        $this->assertEquals((object)[], $expression['$listLocalSessions']);
    }
}
