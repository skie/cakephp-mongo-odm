<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Crustum\Mongo\ODM\Query\SelectQuery;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;

/**
 * Regression net for nested eager-load defects (cake60 `baf8b06251` analog).
 *
 * Covers: nested `innerJoinWith()` conditions staying on their own pipeline
 * stages, and limited queries loading associations nested off another
 * association.
 */
class NestedEagerLoadRegressionTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.ArticlesTags',
        'plugin.Crustum/Mongo.Comments',
        'plugin.Crustum/Mongo.Tags',
        'plugin.Crustum/Mongo.Users',
    ];

    /**
     * Nested matching conditions belong to the target association's stages only.
     *
     * A nested matching builder inherited by every association leading up to
     * its target would apply the target's conditions to the parent stages.
     *
     * @return void
     */
    public function testNestedMatchingConditionsStayOnTheirOwnStages(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');
        $articles->Comments->getTarget()->belongsTo('Users', ['foreignKey' => 'user_id']);
        $articles->belongsToMany('Tags');

        $query = $articles->find()
            ->contain(['Tags'])
            ->innerJoinWith(
                'Comments',
                fn(SelectQuery $q): SelectQuery => $q->innerJoinWith(
                    'Users',
                    fn(SelectQuery $q): SelectQuery => $q->where(['Users.username' => 'mariano']),
                ),
            );

        $this->assertNotEmpty($query->all()->toArray());
        $pipeline = json_encode($query->getEagerLoader()->getAttachedPipeline());
        $this->assertIsString($pipeline);
        $this->assertSame(1, substr_count($pipeline, 'mariano'), $pipeline);
    }

    /**
     * A limited query loads associations nested off another association.
     *
     * The nested load must describe the rows the query returned, not a
     * key-distinct subset of them.
     *
     * @return void
     */
    public function testLimitedQueryLoadsNestedAssociation(): void
    {
        $comments = $this->getCollectionLocator()->get('Comments');
        $comments->belongsTo('Articles');
        $comments->Articles->getTarget()->belongsToMany('Tags');

        $comment = $comments->find()
            ->contain(['Articles' => ['Tags']])
            ->orderBy(['Comments._id' => 'ASC'])
            ->limit(1)
            ->offset(1)
            ->first();

        $this->assertNotNull($comment);
        $article = $comment->get('article');
        $this->assertSame('000000000000000000000001', (string)$article->get('_id'));
        $this->assertCount(2, $article->get('tags'));
    }

    /**
     * A narrowing projection keeps the association sort order.
     *
     * Sort keys dropped by `$project` would order nulls; the sort runs
     * before the projection then, preserving both order and shape.
     *
     * @return void
     */
    public function testNarrowedFieldsKeepSortOrder(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->belongsToMany('Tags');

        $article = $articles->find()
            ->contain(['Tags' => [
                'fields' => ['Tags.name'],
                'sort' => ['Tags._id' => 'DESC'],
            ]])
            ->where(['Articles._id' => '000000000000000000000001'])
            ->first();

        $this->assertNotNull($article);
        $tags = $article->get('tags');
        $this->assertSame(['tag2', 'tag1'], array_column((array)$tags, 'name'));
    }
}
