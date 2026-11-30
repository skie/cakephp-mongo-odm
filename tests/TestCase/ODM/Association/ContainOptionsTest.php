<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;

/**
 * Covers per-association containment options (fields/conditions/sort/limit)
 * applied by the eager-loading path — the ODM equivalent of cake60's joined
 * field selection, without SQL joins.
 */
class ContainOptionsTest extends TestCase
{
    /**
     * Fixtures to be loaded.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
        'plugin.Crustum/Mongo.Comments',
    ];

    public function testPlainContainLoadsFullAssociatedDocument(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()->contain('Authors')->firstOrFail();

        $this->assertNotEmpty($result->author);
        $this->assertSame('mariano', $result->author->name);
        $this->assertSame('000000000000000000000001', $result->author->getId());
    }

    public function testContainFieldsSlimsAssociatedDocument(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->contain(['Authors' => ['fields' => ['name']]])
            ->firstOrFail();

        $this->assertNotEmpty($result->author);
        $this->assertSame('mariano', $result->author->name);
        $this->assertArrayNotHasKey('title', $result->author->toArray());
        $this->assertArrayNotHasKey('body', $result->author->toArray());
        $this->assertArrayNotHasKey('published', $result->author->toArray());
    }

    public function testContainConditionsFilterAssociatedDocuments(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->contain(['Authors' => ['conditions' => ['name' => 'mariano']]])
            ->firstOrFail();
        $this->assertNotEmpty($result->author);
        $this->assertSame('mariano', $result->author->name);

        $noMatch = $articles->find()
            ->contain(['Authors' => ['conditions' => ['name' => 'nobody']]])
            ->firstOrFail();
        $this->assertNull($noMatch->author);
    }

    public function testContainConditionsOnHasMany(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->contain(['Comments' => ['conditions' => ['published' => 'Y']]])
            ->firstOrFail();

        $this->assertNotEmpty($result->comments);
        foreach ($result->comments as $comment) {
            $this->assertSame('Y', $comment->published);
        }
    }

    public function testContainFieldsOnHasMany(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->contain(['Comments' => ['fields' => ['comment']]])
            ->firstOrFail();

        $this->assertNotEmpty($result->comments);
        foreach ($result->comments as $comment) {
            $this->assertNotEmpty($comment->comment);
            $this->assertArrayNotHasKey('published', $comment->toArray());
        }
    }

    public function testContainSortAndLimitOnHasMany(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->contain(['Comments' => ['sort' => ['comment' => 'ASC'], 'limit' => 1]])
            ->firstOrFail();

        $this->assertNotEmpty($result->comments);
        $this->assertCount(1, $result->comments);
    }

    public function testContainOnEmptyResultReturnsEmptyWithoutError(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $results = $articles->find()
            ->where(['title' => 'no-such-title'])
            ->contain(['Comments'])
            ->all();

        $this->assertCount(0, $results);
    }

    /**
     * Lookup-strategy contain applies every sub-pipeline option (conditions,
     * fields, sort, skip, limit) inside the `$lookup` pipeline.
     */
    public function testLookupContainAppliesAllSubPipelineOptions(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->where(['Articles._id' => '000000000000000000000001'])
            ->contain(['Comments' => [
                'strategy' => Association::STRATEGY_LOOKUP,
                'conditions' => ['published' => 'Y'],
                'fields' => ['comment', 'published'],
                'sort' => ['comment' => 'ASC'],
                'skip' => 1,
                'limit' => 1,
            ]])
            ->firstOrFail();

        $this->assertCount(1, $result->comments);
        $this->assertSame('Second Comment for First Article', $result->comments[0]->comment);
        $this->assertSame('Y', $result->comments[0]->published);
    }

    /**
     * Lookup-strategy contain accepts the string sort form and the assoc
     * fields form inside the `$lookup` sub-pipeline.
     */
    public function testLookupContainSortStringAndAssocFields(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->where(['Articles._id' => '000000000000000000000001'])
            ->contain(['Authors' => [
                'strategy' => Association::STRATEGY_LOOKUP,
                'fields' => ['name' => 1],
                'sort' => 'name DESC',
            ]])
            ->firstOrFail();

        $this->assertSame('mariano', $result->author->name);
    }

    /**
     * Lookup-strategy contain with a named finder builds the surrogate target
     * query through the finder closure path.
     */
    public function testLookupContainWithNamedFinder(): void
    {
        $this->setAppNamespace('TestApp');
        $authors = $this->getCollectionLocator()->get('Authors');
        $authors->getAssociation('Articles')->setStrategy(Association::STRATEGY_LOOKUP);

        $result = $authors->find()
            ->where(['Authors._id' => '000000000000000000000001'])
            ->contain(['Articles' => ['finder' => 'published']])
            ->firstOrFail();

        $this->assertCount(2, $result->articles);
        foreach ($result->articles as $article) {
            $this->assertSame('Y', $article->published);
        }
    }

    /**
     * Lookup-strategy contain honors autoFields requested by a queryBuilder
     * select, merging target schema columns into the sub-pipeline projection.
     */
    public function testLookupContainWithAutoFieldsQueryBuilder(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $result = $articles->find()
            ->where(['Articles._id' => '000000000000000000000001'])
            ->contain(['Authors' => [
                'strategy' => Association::STRATEGY_LOOKUP,
                'queryBuilder' => fn($q) => $q->select(['name'])->enableAutoFields(),
            ]])
            ->firstOrFail();

        $this->assertSame('mariano', $result->author->name);
    }

    /**
     * Matching with a field-selecting builder projects only the requested
     * fields onto the matched association property.
     */
    public function testMatchingWithFieldsProjectsAssociation(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $results = $articles->find()
            ->matching('Authors', fn($q) => $q->select(['name'])->where(['Authors.name' => 'mariano']))
            ->toArray();

        $this->assertCount(2, $results);
        foreach ($results as $row) {
            $this->assertSame('mariano', $row->_matchingData['Authors']->name);
        }
    }

    /**
     * Contain-level matching applies conditions, sort, skip and limit from the
     * containment options to the root pipeline.
     */
    public function testContainMatchingWithSortSkipAndLimit(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsTo('Authors');

        $results = $articles->find()
            ->contain(['Authors' => [
                'matching' => true,
                'conditions' => ['name' => 'mariano'],
                'sort' => ['title' => 'DESC'],
                'skip' => 1,
                'limit' => 1,
            ]])
            ->toArray();

        $this->assertCount(1, $results);
        $this->assertSame('First Article', $results[0]->title);
        $this->assertSame('mariano', $results[0]->_matchingData['Authors']->name);
    }
}
