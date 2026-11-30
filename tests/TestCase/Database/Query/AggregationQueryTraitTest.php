<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Query;

use Cake\Database\ExpressionInterface;
use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Closure;
use Crustum\Mongo\Database\Query\SelectQuery;
use InvalidArgumentException;

/**
 * Tests the aggregation sugar methods provided by AggregationQueryTrait.
 */
class AggregationQueryTraitTest extends TestCase
{
    public function testLookupSimpleForm(): void
    {
        $query = (new SelectQuery())
            ->lookup('Comments', [
                'localField' => 'author_id',
                'foreignField' => '_id',
                'as' => 'comments',
            ]);

        self::assertSame([
            ['$lookup' => ['from' => 'Comments', 'localField' => 'author_id', 'foreignField' => '_id', 'as' => 'comments']],
        ], $query->compile()['pipeline']);
    }

    public function testLookupPipelineClosure(): void
    {
        $query = (new SelectQuery())
            ->lookup('Comments', [
                'let' => ['authorId' => '$_id'],
                'pipeline' => static fn(SelectQuery $q): SelectQuery => $q->where(['approved' => true]),
                'as' => 'comments',
            ]);

        self::assertSame([
            ['$lookup' => [
                'from' => 'Comments',
                'let' => ['authorId' => '$_id'],
                'pipeline' => [['$match' => ['approved' => true]]],
                'as' => 'comments',
            ]],
        ], $query->compile()['pipeline']);
    }

    public function testStageSugarMethodsAppendInOrder(): void
    {
        $query = (new SelectQuery())
            ->unwind('$comments')
            ->addFields(['score' => ['$multiply' => ['$x', 2]]])
            ->sample(10)
            ->sortByCount('category')
            ->unsetStage('obsolete');

        self::assertSame([
            ['$unwind' => ['path' => '$comments']],
            ['$addFields' => ['score' => ['$multiply' => ['$x', 2]]]],
            ['$sample' => ['size' => 10]],
            ['$sortByCount' => '$category'],
            ['$unset' => ['obsolete']],
        ], $query->compile()['pipeline']);
    }

    public function testReplaceAndSetSugarMethods(): void
    {
        $query = (new SelectQuery())
            ->replaceRoot('$author')
            ->setFields(['published' => true])
            ->unionWith('archives');

        self::assertSame([
            ['$replaceRoot' => ['newRoot' => '$author']],
            ['$set' => ['published' => true]],
            ['$unionWith' => ['coll' => 'archives']],
        ], $query->compile()['pipeline']);
    }

    /**
     * addFields/setFields accept nested func() expressions (not only raw BSON).
     */
    public function testAddFieldsWithNestedFuncExpressions(): void
    {
        $query = new SelectQuery();
        $f = $query->func();
        $query->addFields([
            'title_upper' => $f->toUpper(['title' => 'identifier']),
            'score' => $f->multiply(
                $f->add('$x', 1),
                2,
            ),
        ]);

        self::assertSame([
            ['$addFields' => [
                'title_upper' => ['$toUpper' => '$title'],
                'score' => ['$multiply' => [
                    ['$add' => ['$x', 1]],
                    2,
                ]],
            ]],
        ], $query->compile()['pipeline']);
    }

    /**
     * setFields also renders func() values directly (and nested).
     */
    public function testSetFieldsWithNestedFuncExpressions(): void
    {
        $query = new SelectQuery();
        $f = $query->func();
        $query->setFields([
            'snippet' => $f->substr(['title' => 'identifier'], 0, 5),
        ]);

        self::assertSame([
            ['$set' => [
                'snippet' => ['$substrCP' => ['$title', 0, 5]],
            ]],
        ], $query->compile()['pipeline']);
    }

    /**
     * Remaining single-stage sugar methods append their stage verbatim.
     */
    public function testRemainingStageSugarMethods(): void
    {
        $query = (new SelectQuery())
            ->facet(['byTag' => [['$sortByCount' => '$tag']]])
            ->replaceWith(['$mergeObjects' => ['$a', '$b']])
            ->search(['text' => ['query' => 'cake', 'path' => 'title']])
            ->vectorSearch(['queryVector' => [0.1, 0.2], 'path' => 'embedding'])
            ->graphLookup('reports', ['startWith' => '$reportsTo', 'connectFromField' => '_id'])
            ->unsetStage(['a', 'b']);

        self::assertSame([
            ['$facet' => ['byTag' => [['$sortByCount' => '$tag']]]],
            ['$replaceWith' => ['replacement' => ['$mergeObjects' => ['$a', '$b']]]],
            ['$search' => ['text' => ['query' => 'cake', 'path' => 'title']]],
            ['$vectorSearch' => ['queryVector' => [0.1, 0.2], 'path' => 'embedding']],
            ['$graphLookup' => ['from' => 'reports', 'startWith' => '$reportsTo', 'connectFromField' => '_id']],
            ['$unset' => ['a', 'b']],
        ], $query->compile()['pipeline']);
    }

    /**
     * Lookup accepts a raw pipeline array without a closure.
     */
    public function testLookupRawPipelineArray(): void
    {
        $pipeline = [['$match' => ['approved' => true]], ['$limit' => 5]];
        $query = (new SelectQuery())
            ->lookup('Comments', [
                'let' => ['authorId' => '$_id'],
                'pipeline' => $pipeline,
                'as' => 'comments',
            ]);

        self::assertSame([
            ['$lookup' => [
                'from' => 'Comments',
                'let' => ['authorId' => '$_id'],
                'pipeline' => $pipeline,
                'as' => 'comments',
            ]],
        ], $query->compile()['pipeline']);
    }

    /**
     * Lookup pipeline closures may build aggregation stages directly.
     */
    public function testLookupPipelineClosureWithStages(): void
    {
        $query = (new SelectQuery())
            ->lookup('Comments', [
                'let' => ['authorId' => '$_id'],
                'pipeline' => static fn(SelectQuery $q): SelectQuery => $q->pipeline([
                    ['$limit' => 5],
                ]),
                'as' => 'comments',
            ]);

        self::assertSame([
            ['$lookup' => [
                'from' => 'Comments',
                'let' => ['authorId' => '$_id'],
                'pipeline' => [['$limit' => 5]],
                'as' => 'comments',
            ]],
        ], $query->compile()['pipeline']);
    }

    /**
     * Lookup pipeline closures returning no query embed an empty match.
     */
    public function testLookupPipelineClosureWithoutResult(): void
    {
        $query = (new SelectQuery())
            ->lookup('Comments', [
                'let' => ['authorId' => '$_id'],
                'pipeline' => static function (SelectQuery $q): void {
                },
                'as' => 'comments',
            ]);

        self::assertSame([
            ['$lookup' => [
                'from' => 'Comments',
                'let' => ['authorId' => '$_id'],
                'pipeline' => [],
                'as' => 'comments',
            ]],
        ], $query->compile()['pipeline']);
    }

    /**
     * addFields/setFields reject non-Mongo Cake expressions.
     */
    public function testAddFieldsRejectsPlainCakeExpression(): void
    {
        $expression = new class implements ExpressionInterface {
            public function sql(ValueBinder $binder): string
            {
                return 'x';
            }

            public function traverse(Closure $callback): static
            {
                return $this;
            }
        };

        $this->expectException(InvalidArgumentException::class);

        (new SelectQuery())->addFields(['bad' => $expression]);
    }

    /**
     * addFields resolves nested expressions inside arrays.
     */
    public function testAddFieldsResolvesNestedArrays(): void
    {
        $query = new SelectQuery();
        $f = $query->func();
        $query->addFields([
            'nested' => ['upper' => $f->toUpper(['title' => 'identifier']), 'raw' => 1],
        ]);

        self::assertSame([
            ['$addFields' => [
                'nested' => ['upper' => ['$toUpper' => '$title'], 'raw' => 1],
            ]],
        ], $query->compile()['pipeline']);
    }
}
