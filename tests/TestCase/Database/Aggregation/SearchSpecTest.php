<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\SearchMetaHelper;
use Crustum\Mongo\Database\Aggregation\SearchSpec;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for SearchSpec operator factories and Search stage wiring.
 */
#[CoversClass(SearchSpec::class)]
class SearchSpecTest extends TestCase
{
    /**
     * Test text operator spec.
     *
     * @return void
     */
    public function testText(): void
    {
        $spec = SearchSpec::text('mongo', 'title');

        $this->assertSame(['text' => ['query' => 'mongo', 'path' => 'title']], $spec);
    }

    /**
     * Test text operator spec with array query/path and options.
     *
     * @return void
     */
    public function testTextWithOptions(): void
    {
        $spec = SearchSpec::text(['mongo', 'db'], ['title', 'body'], [
            'fuzzy' => ['maxEdits' => 2],
        ]);

        $this->assertSame(['mongo', 'db'], $spec['text']['query']);
        $this->assertSame(['title', 'body'], $spec['text']['path']);
        $this->assertSame(['maxEdits' => 2], $spec['text']['fuzzy']);
    }

    /**
     * Test phrase operator spec.
     *
     * @return void
     */
    public function testPhrase(): void
    {
        $spec = SearchSpec::phrase('quick brown fox', 'title', ['slop' => 2]);

        $this->assertSame(
            ['phrase' => ['query' => 'quick brown fox', 'path' => 'title', 'slop' => 2]],
            $spec,
        );
    }

    /**
     * Test compound operator spec drops empty clauses.
     *
     * @return void
     */
    public function testCompound(): void
    {
        $text = SearchSpec::text('mongo', 'title');
        $phrase = SearchSpec::phrase('quick fox', 'body');

        $spec = SearchSpec::compound(must: [$text], should: [$phrase]);

        $this->assertSame(['must' => [$text], 'should' => [$phrase]], $spec['compound']);
        $this->assertArrayNotHasKey('mustNot', $spec['compound']);
        $this->assertArrayNotHasKey('filter', $spec['compound']);
    }

    /**
     * Test range operator spec.
     *
     * @return void
     */
    public function testRange(): void
    {
        $spec = SearchSpec::range('price', ['gte' => 10, 'lt' => 100]);

        $this->assertSame(
            ['range' => ['path' => 'price', 'gte' => 10, 'lt' => 100]],
            $spec,
        );
    }

    /**
     * Test wildcard operator spec.
     *
     * @return void
     */
    public function testWildcard(): void
    {
        $spec = SearchSpec::wildcard('mon*', 'title', ['allowAnalyzedField' => true]);

        $this->assertSame(
            ['wildcard' => ['query' => 'mon*', 'path' => 'title', 'allowAnalyzedField' => true]],
            $spec,
        );
    }

    /**
     * Test SearchSpec output flows through the raw-array search() entry point.
     *
     * @return void
     */
    public function testSearchStageAcceptsSpecOutput(): void
    {
        $builder = new AggregationBuilder();
        $builder->search(SearchSpec::text('mongo', 'title'))->index('default');

        $pipeline = $builder->getPipeline();
        $searchExpr = $pipeline[0]['$search'];
        $this->assertSame('default', $searchExpr['index']);
        $this->assertSame(['query' => 'mongo', 'path' => 'title'], $searchExpr['text']);
    }

    /**
     * Test Search::operator() merges an operator spec into the stage.
     *
     * @return void
     */
    public function testSearchStageOperator(): void
    {
        $builder = new AggregationBuilder();
        $stage = $builder->search(['count' => ['type' => 'total']]);
        $stage->operator(SearchSpec::text('mongo', 'title'));

        $expression = $stage->getExpression();
        $searchExpr = $expression['$search'];
        $this->assertSame(['query' => 'mongo', 'path' => 'title'], $searchExpr['text']);
        $this->assertSame(['type' => 'total'], $searchExpr['count']);
    }

    /**
     * Test SearchMetaHelper output flows through the searchMeta() entry point.
     *
     * @return void
     */
    public function testSearchMetaAcceptsHelperOutput(): void
    {
        $builder = new AggregationBuilder();
        $builder->searchMeta(SearchMetaHelper::combine(
            SearchMetaHelper::facet(
                ['typeFacet' => SearchMetaHelper::stringFacet('type')],
                SearchSpec::text('mongo', 'title'),
            ),
            SearchMetaHelper::count('total'),
        ))->index('default');

        $pipeline = $builder->getPipeline();
        $metaExpr = $pipeline[0]['$searchMeta'];
        $this->assertSame('default', $metaExpr['index']);
        $this->assertSame(['query' => 'mongo', 'path' => 'title'], $metaExpr['facet']['operator']['text']);
        $this->assertSame(
            ['type' => 'string', 'path' => 'type'],
            $metaExpr['facet']['facets']['typeFacet'],
        );
        $this->assertSame(['type' => 'total'], $metaExpr['count']);
    }
}
