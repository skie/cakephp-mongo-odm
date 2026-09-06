<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\SearchMetaHelper;
use Crustum\Mongo\Database\Aggregation\SearchSpec;
use DateTimeImmutable;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use TypeError;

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
     * Test text operator spec with full fuzzy options.
     *
     * @return void
     */
    public function testTextWithFullFuzzyOptions(): void
    {
        $spec = SearchSpec::text('mongo', 'title', [
            'fuzzy' => ['maxEdits' => 2, 'prefixLength' => 2, 'maxExpansions' => 50],
        ]);

        $this->assertSame(
            ['maxEdits' => 2, 'prefixLength' => 2, 'maxExpansions' => 50],
            $spec['text']['fuzzy'],
        );
    }

    /**
     * Test text operator spec with boost score.
     *
     * @return void
     */
    public function testTextWithBoostScore(): void
    {
        $spec = SearchSpec::text('mongo', 'title', ['score' => ['boost' => ['value' => 2]]]);

        $this->assertSame(['boost' => ['value' => 2]], $spec['text']['score']);
    }

    /**
     * Test text operator spec with constant score.
     *
     * @return void
     */
    public function testTextWithConstantScore(): void
    {
        $spec = SearchSpec::text('mongo', 'title', ['score' => ['constant' => ['value' => 5]]]);

        $this->assertSame(['constant' => ['value' => 5]], $spec['text']['score']);
    }

    /**
     * Test text operator spec with function score.
     *
     * @return void
     */
    public function testTextWithFunctionScore(): void
    {
        $score = ['function' => ['multiply' => [['path' => ['value' => 'popularity']]]]];
        $spec = SearchSpec::text('mongo', 'title', ['score' => $score]);

        $this->assertSame($score, $spec['text']['score']);
    }

    /**
     * Test text operator spec with synonyms.
     *
     * @return void
     */
    public function testTextWithSynonyms(): void
    {
        $spec = SearchSpec::text('my query', 'a', ['synonyms' => 'mySynonyms']);

        $this->assertSame(
            ['text' => ['query' => 'my query', 'path' => 'a', 'synonyms' => 'mySynonyms']],
            $spec,
        );
    }

    /**
     * Test compound spec pairing a synonym query with a plain query.
     *
     * @return void
     */
    public function testCompoundWithSynonymAndPlainClauses(): void
    {
        $withSynonyms = SearchSpec::text('my query', 'a', ['synonyms' => 'mySynonyms']);
        $plain = SearchSpec::text('my query', 'a');

        $spec = SearchSpec::compound(should: [$withSynonyms, $plain]);

        $this->assertSame(
            ['should' => [$withSynonyms, $plain]],
            $spec['compound'],
        );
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
     * Test text operator spec passes empty queries through without validation.
     *
     * @return void
     */
    public function testTextWithEmptyQuery(): void
    {
        $this->assertSame(
            ['text' => ['query' => '', 'path' => 'title']],
            SearchSpec::text('', 'title'),
        );
        $this->assertSame(
            ['text' => ['query' => [], 'path' => 'title']],
            SearchSpec::text([], 'title'),
        );
    }

    /**
     * Test range operator spec rejects a non-string path.
     *
     * @return void
     */
    public function testRangeWithArrayPathThrows(): void
    {
        $this->expectException(TypeError::class);

        SearchSpec::range(['price'], ['gte' => 10]);
    }

    /**
     * Test phrase operator spec with array query and path.
     *
     * @return void
     */
    public function testPhraseWithArrays(): void
    {
        $spec = SearchSpec::phrase(['quick', 'fox'], ['title', 'body']);

        $this->assertSame(
            ['phrase' => ['query' => ['quick', 'fox'], 'path' => ['title', 'body']]],
            $spec,
        );
    }

    /**
     * Test phrase operator spec with score option.
     *
     * @return void
     */
    public function testPhraseWithScore(): void
    {
        $spec = SearchSpec::phrase('quick fox', 'title', ['score' => ['boost' => ['value' => 2]]]);

        $this->assertSame(['boost' => ['value' => 2]], $spec['phrase']['score']);
    }

    /**
     * Test phrase operator spec with explicit zero slop.
     *
     * @return void
     */
    public function testPhraseWithZeroSlop(): void
    {
        $spec = SearchSpec::phrase('quick fox', 'title', ['slop' => 0]);

        $this->assertSame(0, $spec['phrase']['slop']);
    }

    /**
     * Test phrase operator spec passes a negative slop through.
     *
     * @return void
     */
    public function testPhraseWithNegativeSlop(): void
    {
        $spec = SearchSpec::phrase('quick fox', 'title', ['slop' => -1]);

        $this->assertSame(-1, $spec['phrase']['slop']);
    }

    /**
     * Test compound operator spec with only a mustNot clause.
     *
     * @return void
     */
    public function testCompoundMustNotOnly(): void
    {
        $text = SearchSpec::text('mongo', 'title');

        $spec = SearchSpec::compound(mustNot: [$text]);

        $this->assertSame(['compound' => ['mustNot' => [$text]]], $spec);
    }

    /**
     * Test compound operator spec with only a filter clause.
     *
     * @return void
     */
    public function testCompoundFilterOnly(): void
    {
        $filter = ['queryString' => ['defaultPath' => 'role', 'query' => 'CLIENT OR PROFESSIONAL']];

        $spec = SearchSpec::compound(filter: [$filter]);

        $this->assertSame(['compound' => ['filter' => [$filter]]], $spec);
    }

    /**
     * Test compound operator spec with all four clauses.
     *
     * @return void
     */
    public function testCompoundAllClauses(): void
    {
        $must = SearchSpec::text('mongo', 'title');
        $mustNot = SearchSpec::text('legacy', 'title');
        $should = SearchSpec::phrase('quick fox', 'body');
        $filter = ['queryString' => ['defaultPath' => 'role', 'query' => 'CLIENT OR PROFESSIONAL']];

        $spec = SearchSpec::compound(must: [$must], mustNot: [$mustNot], should: [$should], filter: [$filter]);

        $this->assertSame(
            ['must' => [$must], 'mustNot' => [$mustNot], 'should' => [$should], 'filter' => [$filter]],
            $spec['compound'],
        );
    }

    /**
     * Test compound operator spec with should clauses and minimumShouldMatch.
     *
     * @return void
     */
    public function testCompoundShouldWithMinimumShouldMatch(): void
    {
        $first = SearchSpec::text('mongo', 'title');
        $second = SearchSpec::text('db', 'title');

        $spec = SearchSpec::compound(should: [$first, $second], options: ['minimumShouldMatch' => 1]);

        $this->assertSame([$first, $second], $spec['compound']['should']);
        $this->assertSame(1, $spec['compound']['minimumShouldMatch']);
    }

    /**
     * Test compound operator spec with score option.
     *
     * @return void
     */
    public function testCompoundWithScore(): void
    {
        $text = SearchSpec::text('mongo', 'title');

        $spec = SearchSpec::compound(must: [$text], options: ['score' => ['boost' => ['value' => 2]]]);

        $this->assertSame(['boost' => ['value' => 2]], $spec['compound']['score']);
    }

    /**
     * Test empty compound operator spec.
     *
     * @return void
     */
    public function testEmptyCompound(): void
    {
        $this->assertSame(['compound' => []], SearchSpec::compound());
    }

    /**
     * Test range operator spec with a gt bound only.
     *
     * @return void
     */
    public function testRangeWithGtOnly(): void
    {
        $spec = SearchSpec::range('price', ['gt' => 10]);

        $this->assertSame(['range' => ['path' => 'price', 'gt' => 10]], $spec);
    }

    /**
     * Test range operator spec with an lte bound only.
     *
     * @return void
     */
    public function testRangeWithLteOnly(): void
    {
        $spec = SearchSpec::range('price', ['lte' => 100]);

        $this->assertSame(['range' => ['path' => 'price', 'lte' => 100]], $spec);
    }

    /**
     * Test range operator spec with a single gte bound.
     *
     * @return void
     */
    public function testRangeWithSingleBound(): void
    {
        $spec = SearchSpec::range('price', ['gte' => 10]);

        $this->assertSame(['range' => ['path' => 'price', 'gte' => 10]], $spec);
    }

    /**
     * Test range operator spec over a token string field.
     *
     * @return void
     */
    public function testRangeWithStringBounds(): void
    {
        $spec = SearchSpec::range('genre', ['gte' => 'a', 'lt' => 'm']);

        $this->assertSame(['range' => ['path' => 'genre', 'gte' => 'a', 'lt' => 'm']], $spec);
    }

    /**
     * Test range operator spec with a date bound.
     *
     * @return void
     */
    public function testRangeWithDateBound(): void
    {
        $date = new DateTimeImmutable('2011-09-01T00:00:00+00:00');

        $spec = SearchSpec::range('released', ['gte' => $date]);

        $this->assertSame($date, $spec['range']['gte']);
        $this->assertSame('released', $spec['range']['path']);
    }

    /**
     * Test range operator spec with an objectId bound.
     *
     * @return void
     */
    public function testRangeWithObjectIdBound(): void
    {
        $id = new ObjectId();

        $spec = SearchSpec::range('_id', ['gte' => $id]);

        $this->assertSame($id, $spec['range']['gte']);
    }

    /**
     * Test range operator spec with score option.
     *
     * @return void
     */
    public function testRangeWithScore(): void
    {
        $spec = SearchSpec::range('price', ['gte' => 10], ['score' => ['constant' => ['value' => 5]]]);

        $this->assertSame(['constant' => ['value' => 5]], $spec['range']['score']);
    }

    /**
     * Test range operator spec with empty bounds keeps the path only.
     *
     * @return void
     */
    public function testRangeWithEmptyBounds(): void
    {
        $spec = SearchSpec::range('price', []);

        $this->assertSame(['range' => ['path' => 'price']], $spec);
    }

    /**
     * Test wildcard operator spec with a single-character pattern.
     *
     * @return void
     */
    public function testWildcardWithQuestionMark(): void
    {
        $spec = SearchSpec::wildcard('m?n?', 'title');

        $this->assertSame(
            ['wildcard' => ['query' => 'm?n?', 'path' => 'title']],
            $spec,
        );
    }

    /**
     * Test wildcard operator spec with an escaped pattern.
     *
     * @return void
     */
    public function testWildcardWithEscapedPattern(): void
    {
        $spec = SearchSpec::wildcard('mon\\*', 'title');

        $this->assertSame('mon\\*', $spec['wildcard']['query']);
    }

    /**
     * Test wildcard operator spec with array query and path.
     *
     * @return void
     */
    public function testWildcardWithArrays(): void
    {
        $spec = SearchSpec::wildcard(['mon*', 'db*'], ['title', 'body']);

        $this->assertSame(
            ['wildcard' => ['query' => ['mon*', 'db*'], 'path' => ['title', 'body']]],
            $spec,
        );
    }

    /**
     * Test wildcard operator spec with allowAnalyzedField disabled.
     *
     * @return void
     */
    public function testWildcardWithAllowAnalyzedFieldFalse(): void
    {
        $spec = SearchSpec::wildcard('mon*', 'title', ['allowAnalyzedField' => false]);

        $this->assertFalse($spec['wildcard']['allowAnalyzedField']);
    }

    /**
     * Test wildcard operator spec without allowAnalyzedField omits the key.
     *
     * @return void
     */
    public function testWildcardWithoutAllowAnalyzedField(): void
    {
        $spec = SearchSpec::wildcard('mon*', 'title');

        $this->assertArrayNotHasKey('allowAnalyzedField', $spec['wildcard']);
    }

    /**
     * Test wildcard operator spec with score option.
     *
     * @return void
     */
    public function testWildcardWithScore(): void
    {
        $spec = SearchSpec::wildcard('mon*', 'title', ['score' => ['boost' => ['value' => 2]]]);

        $this->assertSame(['boost' => ['value' => 2]], $spec['wildcard']['score']);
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

    /**
     * Test equals operator spec.
     *
     * @return void
     */
    public function testEquals(): void
    {
        $spec = SearchSpec::equals('status', 'active');

        $this->assertSame(['path' => 'status', 'value' => 'active'], $spec['equals']);
    }

    /**
     * Test in operator spec reindexes values.
     *
     * @return void
     */
    public function testIn(): void
    {
        $spec = SearchSpec::in('status', [2 => 'a', 5 => 'b']);

        $this->assertSame(['path' => 'status', 'value' => ['a', 'b']], $spec['in']);
    }

    /**
     * Test equals/in specs flow through compound filter clauses.
     *
     * @return void
     */
    public function testCompoundWithEqualsAndInFilters(): void
    {
        $spec = SearchSpec::compound(
            mustNot: [SearchSpec::in('status', ['archived'])],
            should: [SearchSpec::text('mongo', 'title')],
            filter: [SearchSpec::equals('published', true)],
            options: ['minimumShouldMatch' => 1],
        );

        $compound = $spec['compound'];
        $this->assertSame([['equals' => ['path' => 'published', 'value' => true]]], $compound['filter']);
        $this->assertSame([['in' => ['path' => 'status', 'value' => ['archived']]]], $compound['mustNot']);
        $this->assertSame(1, $compound['minimumShouldMatch']);
    }
}
