<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation\Stage;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Stage\Search;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for Search aggregation stage
 */
#[CoversClass(Search::class)]
class SearchTest extends TestCase
{
    /**
     * Test basic search stage
     */
    public function testBasicSearch(): void
    {
        $builder = new AggregationBuilder();
        $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertArrayHasKey('$search', $pipeline[0]);

        $searchExpr = $pipeline[0]['$search'];
        $this->assertSame(['query' => 'test', 'path' => 'title'], $searchExpr['text']);
        $this->assertArrayNotHasKey('search', $searchExpr);
    }

    /**
     * Test search with index
     */
    public function testSearchWithIndex(): void
    {
        $builder = new AggregationBuilder();
        $builder->search(['text' => ['query' => 'test', 'path' => 'title']])
            ->index('default');

        $pipeline = $builder->getPipeline();
        $searchExpr = $pipeline[0]['$search'];
        $this->assertEquals('default', $searchExpr['index']);
        $this->assertSame(['query' => 'test', 'path' => 'title'], $searchExpr['text']);
        $this->assertArrayNotHasKey('search', $searchExpr);
    }

    /**
     * Test search stage directly
     */
    public function testSearchStageDirect(): void
    {
        $builder = new AggregationBuilder();
        $stage = new Search($builder, ['text' => ['query' => 'test']]);
        $stage->index('default');

        $expression = $stage->getExpression();
        $this->assertArrayHasKey('$search', $expression);
        $searchExpr = $expression['$search'];
        $this->assertEquals('default', $searchExpr['index']);
        $this->assertSame(['query' => 'test'], $searchExpr['text']);
        $this->assertArrayNotHasKey('search', $searchExpr);
    }

    /**
     * Test option() merges stage-level fields over the operator spec
     */
    public function testSearchOption(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->option('returnStoredSource', true)->option('scoreDetails', true);

        $expression = $stage->getExpression();
        $searchExpr = $expression['$search'];
        $this->assertTrue($searchExpr['returnStoredSource']);
        $this->assertTrue($searchExpr['scoreDetails']);
        $this->assertSame(['query' => 'test', 'path' => 'title'], $searchExpr['text']);
    }

    /**
     * Test options() merges several stage-level fields at once
     */
    public function testSearchOptions(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->options([
            'concurrent' => true,
            'count' => ['type' => 'lowerBound'],
            'highlight' => ['path' => 'title'],
            'sort' => ['released' => -1],
            'tracking' => ['searchTerms' => 'test'],
            'searchAfter' => 'token-after',
            'searchBefore' => 'token-before',
        ]);

        $expression = $stage->getExpression();
        $searchExpr = $expression['$search'];
        $this->assertTrue($searchExpr['concurrent']);
        $this->assertSame(['type' => 'lowerBound'], $searchExpr['count']);
        $this->assertSame(['path' => 'title'], $searchExpr['highlight']);
        $this->assertSame(['released' => -1], $searchExpr['sort']);
        $this->assertSame(['searchTerms' => 'test'], $searchExpr['tracking']);
        $this->assertSame('token-after', $searchExpr['searchAfter']);
        $this->assertSame('token-before', $searchExpr['searchBefore']);
    }

    /**
     * Test options() wins over the constructor spec on key conflicts
     */
    public function testSearchOptionsWinOverSpec(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test'], 'returnStoredSource' => false]);
        $stage->option('returnStoredSource', true);

        $expression = $stage->getExpression();
        $this->assertTrue($expression['$search']['returnStoredSource']);
    }

    /**
     * Test repeated options() calls keep the latest fields on key conflicts
     */
    public function testSearchOptionsKeepLatestOnConflict(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->options(['returnStoredSource' => true])->options(['returnStoredSource' => false]);

        $expression = $stage->getExpression();
        $this->assertFalse($expression['$search']['returnStoredSource']);
    }

    /**
     * Test explicit index() wins over an index passed through options
     */
    public function testSearchIndexWinsOverOptions(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->options(['index' => 'other'])->index('default');

        $expression = $stage->getExpression();
        $this->assertSame('default', $expression['$search']['index']);
    }

    /**
     * Test repeated operator() calls keep the latest spec on key conflicts
     */
    public function testSearchOperatorKeepsLatestOnConflict(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'first', 'path' => 'title']]);
        $stage->operator(['text' => ['query' => 'second', 'path' => 'title']]);

        $expression = $stage->getExpression();
        $this->assertSame('second', $expression['$search']['text']['query']);
    }

    /**
     * Test operator() carrying an index key loses to explicit index()
     */
    public function testSearchOperatorIndexLosesToExplicitIndex(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->operator(['index' => 'other'])->index('default');

        $expression = $stage->getExpression();
        $this->assertSame('default', $expression['$search']['index']);
    }

    /**
     * Test empty search spec compiles to an empty body
     */
    public function testEmptySearch(): void
    {
        $builder = new AggregationBuilder();
        $builder->search([]);

        $pipeline = $builder->getPipeline();
        $this->assertCount(1, $pipeline);
        $this->assertSame([], $pipeline[0]['$search']);
    }

    /**
     * Test empty operator() merge keeps the existing spec
     */
    public function testEmptyOperatorMerge(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['text' => ['query' => 'test', 'path' => 'title']]);
        $stage->operator([]);

        $expression = $stage->getExpression();
        $this->assertSame(['query' => 'test', 'path' => 'title'], $expression['$search']['text']);
    }

    /**
     * Test near operator passes through the search stage raw
     */
    public function testSearchWithNearOperator(): void
    {
        $origin = new DateTimeImmutable('2011-09-01T00:00:00+00:00');
        $near = ['near' => ['path' => 'released', 'origin' => $origin, 'pivot' => 7776000000]];

        $builder = new AggregationBuilder();
        $builder->search($near);

        $pipeline = $builder->getPipeline();
        $searchExpr = $pipeline[0]['$search'];
        $this->assertSame('released', $searchExpr['near']['path']);
        $this->assertSame($origin, $searchExpr['near']['origin']);
        $this->assertSame(7776000000, $searchExpr['near']['pivot']);
    }

    /**
     * Test near operator passes through with stage-level options
     */
    public function testSearchWithNearOperatorAndOptions(): void
    {
        $origin = new DateTimeImmutable('2011-09-01T00:00:00+00:00');
        $near = ['near' => ['path' => 'released', 'origin' => $origin, 'pivot' => 7776000000]];

        $builder = new AggregationBuilder();
        $stage = $builder->search($near);
        $stage->options(['returnStoredSource' => true, 'scoreDetails' => true, 'index' => 'index']);

        $expression = $stage->getExpression();
        $searchExpr = $expression['$search'];
        $this->assertSame('index', $searchExpr['index']);
        $this->assertSame($near['near'], $searchExpr['near']);
        $this->assertTrue($searchExpr['returnStoredSource']);
        $this->assertTrue($searchExpr['scoreDetails']);
    }

    /**
     * Test queryString operator passes through the search stage raw
     */
    public function testSearchWithQueryStringOperator(): void
    {
        $builder = new AggregationBuilder();
        $builder->search(['queryString' => ['query' => 'test', 'defaultPath' => '']]);

        $pipeline = $builder->getPipeline();
        $this->assertSame(
            ['query' => 'test', 'defaultPath' => ''],
            $pipeline[0]['$search']['queryString'],
        );
    }
}
