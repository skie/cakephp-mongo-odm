<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Query;

use Crustum\Mongo\ODM\Query\SelectQuery;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

use function Crustum\Mongo\Database\Expression\outerRef;

/**
 * End-to-end tests for correlated `whereExists()` / `whereNotExists()` /
 * `whereInQuery()` / `whereNotInQuery()` semi-joins (plan 78).
 *
 * Seed: `Authors` (mariano/1, nate/2, larry/3, garrett/4) and `Articles`
 * (two for author 1, one for author 3). Every correlated match must return
 * each author once (no `$unwind` fan-out) and leave no temp field behind.
 */
#[CoversClass(SelectQuery::class)]
class SelectQueryExistsTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
        'plugin.Crustum/Mongo.AuthorsTags',
        'plugin.Crustum/Mongo.Comments',
        'plugin.Crustum/Mongo.Posts',
        'plugin.Crustum/Mongo.Tags',
    ];

    public function testWhereExistsEndToEnd(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);
        $rows = $authors->find()->whereExists($sub)->all();

        $this->assertCount(2, $rows);
        $names = [];
        foreach ($rows as $document) {
            $data = $document->toArray();
            $this->assertArrayNotHasKey('__exists_0', $data);
            $names[] = $data['name'];
        }
        sort($names);
        $this->assertSame(['larry', 'mariano'], $names);
    }

    public function testWhereNotExistsEndToEnd(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);
        $rows = $authors->find()->whereNotExists($sub)->all();

        $this->assertCount(2, $rows);
        $names = [];
        foreach ($rows as $document) {
            $names[] = $document->toArray()['name'];
        }
        sort($names);
        $this->assertSame(['garrett', 'nate'], $names);
    }

    public function testWhereExistsWithExtraCondition(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()
            ->where(['title' => 'First Article'])
            ->where(['author_id' => outerRef('_id')]);
        $rows = $authors->find()->whereExists($sub)->all();

        $this->assertCount(1, $rows);
        $this->assertSame('mariano', $rows->first()->toArray()['name']);
    }

    public function testWhereInQueryEndToEnd(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);
        $rows = $authors->find()->whereInQuery($sub)->all();

        $this->assertCount(2, $rows);
    }

    public function testWhereNotInQueryEndToEnd(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);
        $rows = $authors->find()->whereNotInQuery($sub)->all();

        $this->assertCount(2, $rows);
    }

    public function testCountOverExistsUsesAggregatePath(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);

        $this->assertSame(2, $authors->find()->whereExists($sub)->count());
        $this->assertSame(2, $authors->find()->whereNotExists($sub)->count());
    }

    public function testTwoExistsOnDifferentCollections(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');
        $posts = $this->getCollectionLocator()->get('Posts');

        $withArticles = $articles->find()->where(['author_id' => outerRef('_id')]);
        $withFirstPost = $posts->find()
            ->where(['title' => 'First Post'])
            ->where(['author_id' => outerRef('_id')]);

        $rows = $authors->find()
            ->whereExists($withArticles)
            ->whereExists($withFirstPost)
            ->all();

        $this->assertCount(1, $rows);
        $data = $rows->first()->toArray();
        $this->assertSame('mariano', $data['name']);
        $this->assertArrayNotHasKey('__exists_0', $data);
        $this->assertArrayNotHasKey('__exists_1', $data);
    }

    public function testExistsPlusNotExistsOnDifferentCollections(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');
        $posts = $this->getCollectionLocator()->get('Posts');

        $withArticles = $articles->find()->where(['author_id' => outerRef('_id')]);
        $withSecondPost = $posts->find()
            ->where(['title' => 'Second Post'])
            ->where(['author_id' => outerRef('_id')]);

        $rows = $authors->find()
            ->whereExists($withArticles)
            ->whereNotExists($withSecondPost)
            ->all();

        $this->assertCount(1, $rows);
        $this->assertSame('mariano', $rows->first()->toArray()['name']);
    }

    public function testWhereExistsThroughJunctionJoin(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $tags = $this->getCollectionLocator()->get('Tags');

        $sub = $tags->find()
            ->join(['jt' => 'authors_tags'], fn($q) => $q->where(
                fn($exp) => $exp->equalFields('tags._id', 'jt.tag_id'),
            ))
            ->where(['jt.author_id' => outerRef('_id')]);

        $rows = $authors->find()->whereExists($sub)->all();

        // larry and nate both hold two junction rows: no duplicates.
        $this->assertCount(2, $rows);
        $names = [];
        foreach ($rows as $document) {
            $data = $document->toArray();
            $this->assertArrayNotHasKey('__exists_0', $data);
            $names[] = $data['name'];
        }
        sort($names);
        $this->assertSame(['larry', 'nate'], $names);
    }

    public function testWhereExistsThroughJunctionJoinWithTargetCondition(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $tags = $this->getCollectionLocator()->get('Tags');

        $sub = $tags->find()
            ->where(['name' => 'tag2'])
            ->join(['jt' => 'authors_tags'], fn($q) => $q->where(
                fn($exp) => $exp->equalFields('tags._id', 'jt.tag_id'),
            ))
            ->where(['jt.author_id' => outerRef('_id')]);

        $rows = $authors->find()->whereExists($sub)->all();

        $this->assertCount(1, $rows);
        $this->assertSame('larry', $rows->first()->toArray()['name']);
    }

    public function testSubqueryWithContainThrows(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()
            ->contain(['Tags'])
            ->where(['author_id' => outerRef('_id')]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('contain()/matching()');
        $authors->find()->whereExists($sub);
    }

    public function testOuterMatchingComposesWithExists(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $comments = $this->getCollectionLocator()->get('Comments');
        $articles->belongsTo('Authors');

        $withComments = $comments->find()->where(['article_id' => outerRef('_id')]);
        $rows = $articles->find()
            ->matching('Authors')
            ->whereExists($withComments)
            ->all();

        // Articles 1 and 2 have both an author and comments; article 3 has no comments.
        $this->assertCount(2, $rows);
        $titles = [];
        foreach ($rows as $document) {
            $data = $document->toArray();
            $this->assertArrayNotHasKey('__exists_0', $data);
            $this->assertArrayHasKey('_matchingData', $data);
            $titles[] = $data['title'];
        }
        sort($titles);
        $this->assertSame(['First Article', 'Second Article'], $titles);
    }

    public function testOuterContainComposesWithExists(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $comments = $this->getCollectionLocator()->get('Comments');
        $articles->belongsTo('Authors');

        $withComments = $comments->find()->where(['article_id' => outerRef('_id')]);
        $rows = $articles->find()
            ->contain(['Authors'])
            ->whereExists($withComments)
            ->all();

        $this->assertCount(2, $rows);
        foreach ($rows as $document) {
            $this->assertArrayNotHasKey('__exists_0', $document->toArray());
            $author = $document->get('author');
            $this->assertNotNull($author);
            $this->assertNotEmpty($author->get('name'));
        }
    }

    public function testOuterJoinComposesWithExists(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $comments = $this->getCollectionLocator()->get('Comments');

        $withComments = $comments->find()->where(['article_id' => outerRef('_id')]);
        $rows = $articles->find()
            ->select(['title', 'person.name'])
            ->join(['person' => 'authors'], fn($q) => $q->where(
                fn($exp) => $exp->equalFields('Articles.author_id', 'person._id'),
            ))
            ->whereExists($withComments)
            ->hydrate(false)
            ->all();

        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('__exists_0', $row);
            $this->assertNotEmpty($row['person']['name']);
        }
    }

    public function testWhereExistsCompilesThroughOdmInheritance(): void
    {
        $authors = $this->getCollectionLocator()->get('Authors');
        $articles = $this->getCollectionLocator()->get('Articles');

        $sub = $articles->find()->where(['author_id' => outerRef('_id')]);
        $query = $authors->find()->whereExists($sub);

        $this->assertQueryLookupStage(
            $query,
            [
                'from' => 'articles',
                'let' => ['source__id' => '$_id'],
                'as' => '__exists_0',
            ],
        );
        $this->assertPipelineContains(
            [
                1 => ['$match' => ['__exists_0' => ['$ne' => []]]],
                2 => ['$unset' => '__exists_0'],
            ],
            $query->clause('pipeline'),
        );
    }
}
