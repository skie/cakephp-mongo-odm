<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\Documents;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for Documents aggregation stage
 */
#[CoversClass(Documents::class)]
class DocumentsTest extends TestCase
{
    /**
     * Test basic documents stage
     */
    public function testBasicDocuments(): void
    {
        $builder = new AggregationBuilder();
        $builder->documents([['a' => 1], ['a' => 2]]);

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$documents', $pipeline[0]);
        $this->assertSame([['a' => 1], ['a' => 2]], $pipeline[0]['$documents']);
    }

    /**
     * Test documents stage directly with addDocument fluent
     */
    public function testDocumentsStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new Documents($builder);
        $stage->addDocument(['a' => 1]);

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$documents', $expression);
        $this->assertSame([['a' => 1]], $expression['$documents']);
    }

    /**
     * Test fluent chaining returns same stage
     */
    public function testFluentChaining(): void
    {
        $builder = new AggregationBuilder();
        $stage = new Documents($builder);
        $this->assertSame($stage, $stage->addDocument(['a' => 1]));
    }
}
