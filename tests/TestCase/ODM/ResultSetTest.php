<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\ODM\ResultSet;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use UnexpectedValueException;

/**
 * ResultSet test case.
 *
 * @ported-from \Cake\Test\TestCase\ORM\ResultSetTest
 */
#[CoversClass(ResultSet::class)]
class ResultSetTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
        'plugin.Crustum/Mongo.Comments',
        'plugin.Crustum/Mongo.Tags',
        'plugin.Crustum/Mongo.ArticlesTags',
    ];

    /**
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected $collection;

    /**
     * @var array
     */
    protected $fixtureData;

    /**
     * @var \Cake\Datasource\ConnectionInterface
     */
    protected $connection;

    /**
     * setup
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->collection = $this->getCollectionLocator()->get('Articles');

        $this->fixtureData = [
            ['_id' => '000000000000000000000001', 'author_id' => '000000000000000000000001', 'title' => 'First Article', 'body' => 'First Article Body', 'published' => 'Y'],
            ['_id' => '000000000000000000000002', 'author_id' => '000000000000000000000003', 'title' => 'Second Article', 'body' => 'Second Article Body', 'published' => 'Y'],
            ['_id' => '000000000000000000000003', 'author_id' => '000000000000000000000001', 'title' => 'Third Article', 'body' => 'Third Article Body', 'published' => 'Y'],
        ];
    }

    /**
     * Test that result sets can be rewound and re-used.
     */
    public function testRewind(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();
        $first = [];
        $second = [];
        foreach ($results as $result) {
            $first[] = $result;
        }

        foreach ($results as $result) {
            $second[] = $result;
        }

        $this->assertEquals($first, $second);
    }

    /**
     * An integration test for testing serialize and unserialize features.
     *
     * Compare the results of a query with the results iterated, with
     * those of a different query that have been serialized/unserialized.
     */
    public function testSerialization(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();
        $expected = $results->toArray();

        $query2 = $this->collection->find('all');
        $results2 = $query2->all();
        $serialized = serialize($results2);
        $outcome = unserialize($serialized);
        $this->assertEquals($expected, $outcome->toArray());
    }

    /**
     * Test iteration after serialization
     */
    public function testIteratorAfterSerializationNoHydration(): void
    {
        $query = $this->collection->find('all')->hydrate(false);
        $results = unserialize(serialize($query->all()));

        // Use a loop to test Iterator implementation
        foreach ($results as $i => $row) {
            $this->assertEquals($this->fixtureData[$i], $row, "Row {$i} does not match");
        }
    }

    /**
     * Test iteration after serialization
     */
    public function testIteratorAfterSerializationHydrated(): void
    {
        $query = $this->collection->find('all');
        $results = unserialize(serialize($query->all()));

        // Use a loop to test Iterator implementation
        foreach ($results as $i => $row) {
            $expected = new Document($this->fixtureData[$i]);
            $expected->setNew(false);
            $expected->setSource($this->collection->getAlias());
            $expected->clean();
            $this->assertEquals($expected, $row, "Row {$i} does not match");
        }
    }

    /**
     * Test converting result sets into JSON
     */
    public function testJsonSerialize(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();

        $expected = json_encode($this->fixtureData);
        $this->assertEquals($expected, json_encode($results));
    }

    /**
     * Test first() method with a statement backed result set.
     */
    public function testFirst(): void
    {
        $query = $this->collection->find('all');
        $results = $query->hydrate(false)->all();

        $row = $results->first();
        $this->assertEquals($this->fixtureData[0], $row);

        $row = $results->first();
        $this->assertEquals($this->fixtureData[0], $row);
    }

    /**
     * Test first() method with a result set that has been unserialized
     */
    public function testFirstAfterSerialize(): void
    {
        $query = $this->collection->find('all');
        $results = $query->hydrate(false)->all();
        $results = unserialize(serialize($results));

        $row = $results->first();
        $this->assertEquals($this->fixtureData[0], $row);

        $this->assertSame($row, $results->first());
        $this->assertSame($row, $results->first());
    }

    /**
     * Test the countable interface.
     */
    public function testCount(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();

        $this->assertCount(3, $results, 'Should be countable and 3');
    }

    /**
     * Test the countable interface after unserialize
     */
    public function testCountAfterSerialize(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();
        $results = unserialize(serialize($results));

        $this->assertCount(3, $results, 'Should be countable and 3');
    }

    /**
     * Integration test to show methods from CollectionTrait work
     */
    public function testGroupBy(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all()->groupBy('author_id')->toArray();
        $options = [
            'markNew' => false,
            'markClean' => true,
            'source' => $this->collection->getAlias(),
        ];

        $expected = [
            '000000000000000000000001' => [
                new Document($this->fixtureData[0], $options),
                new Document($this->fixtureData[2], $options),
            ],
            '000000000000000000000003' => [
                new Document($this->fixtureData[1], $options),
            ],
        ];
        $this->assertEquals($expected, $results);
    }

    /**
     * Tests __debugInfo
     */
    public function testDebugInfo(): void
    {
        $query = $this->collection->find('all');
        $results = $query->all();
        $expected = [
            'count' => 3,
            'items' => $results->toArray(),
        ];
        $this->assertSame($expected, $results->__debugInfo());
    }

    /**
     * Ensure that isEmpty() on a ResultSet doesn't result in loss
     * of records. This behavior is provided by CollectionTrait.
     */
    public function testIsEmptyDoesNotConsumeData(): void
    {
        $collection = $this->getCollectionLocator()->get('Comments');
        $query = $collection->find()
            ->formatResults(fn($results) => $results);
        $res = $query->all();
        $res->isEmpty();
        $this->assertCount(6, $res->toArray());
    }

    /**
     * Test that ResultSet
     */
    public function testCollectionMinAndMax(): void
    {
        $query = $this->collection->find('all');

        $min = $query->all()->min('_id');
        $minExpected = $this->collection->get('000000000000000000000001');

        $max = $query->all()->max('_id');
        $maxExpected = $this->collection->get('000000000000000000000003');

        $this->assertEquals($minExpected, $min);
        $this->assertEquals($maxExpected, $max);
    }

    /**
     * Test that ResultSet
     */
    public function testCollectionMinAndMaxWithAggregateField(): void
    {
        $query = $this->collection->find();
        $query->select([
            'counter' => $query->func()->count(),
        ])->groupBy('author_id');

        $results = $query->all();
        $min = $results->min('counter');
        $max = $results->max('counter');

        $this->assertTrue($max > $min);
    }

    /**
     * Test facet rows expose paging totals through delegation.
     *
     * @return void
     */
    public function testPagingTotalsDelegate(): void
    {
        $results = new ResultSet([
            [
                'docs' => [['title' => 'First'], ['title' => 'Second']],
                'count' => [['totalElements' => 7]],
            ],
        ]);

        $this->assertSame(7, $results->totalElements());
        $this->assertSame(3, $results->totalPages(3));
        $this->assertSame(0, $results->totalPages(0));
    }

    /**
     * Test empty facet branches report zero without throwing.
     *
     * @return void
     */
    public function testPagingTotalsEmpty(): void
    {
        $results = new ResultSet([['docs' => [], 'count' => []]]);

        $this->assertSame(0, $results->totalElements());
        $this->assertSame(0, $results->totalPages(5));
    }

    /**
     * Test non-facet shapes throw on the paging accessors.
     *
     * @return void
     */
    public function testPagingTotalsRejectPlainShapes(): void
    {
        $results = new ResultSet([['title' => 'First']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Application not possible, use the GetResult method.');

        $results->totalElements();
    }

    /**
     * Test that the result set exposes its originating query.
     */
    public function testGetQueryReturnsBoundQuery(): void
    {
        $query = $this->collection->find('all');
        $results = new ResultSet([], $query);

        $this->assertSame($query, $results->getQuery());

        $bare = new ResultSet([]);
        $this->assertNull($bare->getQuery());
    }

    /**
     * Test that rebinding the query rebuilds the association map.
     */
    public function testSetQueryRebindsAssociationMap(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $query = $articles->find()
            ->contain(['Comments'])
            ->where(['Articles._id' => '000000000000000000000001']);

        $results = new ResultSet([]);
        $results->setQuery($query);

        $this->assertSame($query, $results->getQuery());
        $this->assertSame([], $results->toArray());

        $hydrated = $query->all()->toArray();
        $this->assertNotEmpty($hydrated[0]->comments);
    }

    /**
     * Test that rows pass through untouched when no query is bound.
     */
    public function testResultSetWithoutQueryExposesRows(): void
    {
        $rows = [
            ['_id' => 'x', 'title' => 'A'],
            ['_id' => 'y', 'title' => 'B'],
        ];
        $results = new ResultSet($rows);

        $this->assertSame($rows, $results->toArray());
        $this->assertSame(2, $results->count());
    }

    /**
     * Test hydrated matching on a has-many association.
     */
    public function testMatchingHydratedHasMany(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $result = $articles->find()
            ->matching('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->first();

        $this->assertNotNull($result);
        $this->assertSame('000000000000000000000001', $result->getId());
        $this->assertArrayHasKey('Comments', $result->get('_matchingData'));
        $matching = $result->get('_matchingData')['Comments'];
        $this->assertInstanceOf(Document::class, $matching);
        $this->assertSame('Second Comment for First Article', $matching->comment);
    }

    /**
     * Test unhydrated matching on a has-many association.
     */
    public function testMatchingUnhydratedHasMany(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $row = $articles->find()
            ->matching('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->hydrate(false)
            ->first();

        $this->assertSame('000000000000000000000001', $row['_id']);
        $this->assertArrayHasKey('_matchingData', $row);
        $this->assertSame('Second Comment for First Article', $row['_matchingData']['Comments']['comment']);
    }

    /**
     * Test that notMatching filters rows without exposing matching data.
     */
    public function testNotMatchingHidesMatchingData(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $rows = $articles->find()
            ->notMatching('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->hydrate(false)
            ->orderBy(['Articles._id' => 'ASC'])
            ->toArray();

        $this->assertSame(
            ['000000000000000000000002', '000000000000000000000003'],
            array_column($rows, '_id'),
        );
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('_matchingData', $row);
        }

        $result = $articles->find()
            ->notMatching('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->orderBy(['Articles._id' => 'ASC'])
            ->first();
        $this->assertNull($result->get('_matchingData'));
    }

    /**
     * Test that innerJoinWith filters rows without exposing matching data.
     */
    public function testInnerJoinWithHidesMatchingData(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $rows = $articles->find()
            ->innerJoinWith('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->hydrate(false)
            ->toArray();

        $this->assertCount(1, $rows);
        $this->assertSame('000000000000000000000001', $rows[0]['_id']);
        $this->assertArrayNotHasKey('_matchingData', $rows[0]);

        $result = $articles->find()
            ->innerJoinWith('Comments', fn($q) => $q->where(['Comments.user_id' => '000000000000000000000004']))
            ->first();
        $this->assertNull($result->get('_matchingData'));
    }

    /**
     * Test matching combined with contain on the same association (hydrated).
     */
    public function testMatchingWithContainSameAssociationHydrated(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $result = $articles->find()
            ->matching('Tags', fn($q) => $q->where(['Tags._id' => '000000000000000000000002']))
            ->contain('Tags')
            ->first();

        $this->assertNotNull($result);
        $this->assertCount(2, $result->get('tags'));
        $tags = (array)$result->get('tags');
        $this->assertSame('tag1', $tags[0]['name']);
        $this->assertSame('tag2', $result->get('_matchingData')['Tags']->name);
    }

    /**
     * Test matching combined with contain on the same association (unhydrated).
     */
    public function testMatchingWithContainSameAssociationUnhydrated(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $row = $articles->find()
            ->matching('Tags', fn($q) => $q->where(['Tags._id' => '000000000000000000000002']))
            ->contain('Tags')
            ->hydrate(false)
            ->first();

        $this->assertArrayHasKey('tags', $row);
        $this->assertArrayNotHasKey('_join_tags', $row);
        $this->assertArrayHasKey('_matchingData', $row);
        $this->assertSame('tag2', $row['_matchingData']['Tags']['name']);
        $this->assertArrayHasKey('_joinData', $row['tags'][0]);
    }

    /**
     * Test matching a belongs-to-many association exposes the junction row (hydrated).
     */
    public function testMatchingBelongsToManyWithJunctionHydrated(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $result = $articles->find()
            ->matching('Tags', fn($q) => $q->where(['Tags._id' => '000000000000000000000003']))
            ->first();

        $this->assertNotNull($result);
        $matching = $result->get('_matchingData');
        $this->assertSame('tag3', $matching['Tags']->name);
        $this->assertSame('000000000000000000000002', $matching['ArticlesTags']->article_id);
        $this->assertSame('000000000000000000000003', $matching['ArticlesTags']->tag_id);
    }

    /**
     * Test matching a belongs-to-many association exposes the junction row (unhydrated).
     */
    public function testMatchingBelongsToManyUnhydrated(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $row = $articles->find()
            ->matching('Tags', fn($q) => $q->where(['Tags._id' => '000000000000000000000003']))
            ->hydrate(false)
            ->first();

        $this->assertSame('000000000000000000000002', $row['_id']);
        $this->assertSame('tag3', $row['_matchingData']['Tags']['name']);
        $this->assertSame('000000000000000000000002', $row['_matchingData']['ArticlesTags']['article_id']);
        $this->assertSame('000000000000000000000003', $row['_matchingData']['ArticlesTags']['tag_id']);
    }

    /**
     * Test unhydrated belongs-to-many containment resolves junction data.
     */
    public function testBelongsToManyContainUnhydratedResolvesJoinData(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $rows = $articles->find()
            ->contain(['Tags'])
            ->hydrate(false)
            ->orderBy(['Articles._id' => 'ASC'])
            ->toArray();

        $this->assertCount(2, $rows[0]['tags']);
        $this->assertSame('tag1', $rows[0]['tags'][0]['name']);
        $this->assertSame('000000000000000000000001', $rows[0]['tags'][0]['_joinData']['article_id']);
        $this->assertArrayNotHasKey('_join_tags', $rows[0]);
        $this->assertSame([], $rows[2]['tags']);
        $this->assertArrayNotHasKey('_join_tags', $rows[2]);
    }

    /**
     * Test an include projection trims root fields.
     */
    public function testSelectIncludeProjectionTrimsRootFields(): void
    {
        $row = $this->collection->find()
            ->select(['title'])
            ->disableAutoFields()
            ->hydrate(false)
            ->first();

        $this->assertSame('First Article', $row['title']);
        $this->assertArrayNotHasKey('body', $row);
    }

    /**
     * Test an exclude projection drops the excluded fields.
     */
    public function testSelectExcludeProjectionDropsFields(): void
    {
        $row = $this->collection->find()
            ->select(['body' => 0])
            ->disableAutoFields()
            ->hydrate(false)
            ->first();

        $this->assertArrayNotHasKey('body', $row);
        $this->assertSame('First Article', $row['title']);
    }

    /**
     * Test an aliased select keeps the alias on the row.
     */
    public function testSelectAliasProjectionKeepsAlias(): void
    {
        $comments = $this->getCollectionLocator()->get('Comments');
        $row = $comments->find()
            ->select(['created', 'updated_time' => 'updated'])
            ->hydrate(false)
            ->first();

        $this->assertArrayHasKey('created', $row);
        $this->assertArrayHasKey('updated_time', $row);
    }

    /**
     * Test a limited projection keeps contained association properties.
     */
    public function testSelectContainKeepsAssociationProperty(): void
    {
        $this->collection->belongsTo('Authors');
        $row = $this->collection->find()
            ->select(['Articles._id', 'Articles.title'])
            ->contain(['Authors'])
            ->where(['Articles._id' => '000000000000000000000001'])
            ->hydrate(false)
            ->first();

        $this->assertSame('First Article', $row['title']);
        $this->assertArrayHasKey('author', $row);
        $this->assertSame('mariano', $row['author']['name']);
    }

    /**
     * Test a select-strategy contain does not force its property into the projection.
     */
    public function testSelectWithSelectStrategyContain(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags', ['strategy' => 'select']);

        $row = $articles->find()
            ->select(['Articles.title'])
            ->disableAutoFields()
            ->contain(['Tags'])
            ->hydrate(false)
            ->first();

        $this->assertSame('First Article', $row['title']);
        $this->assertArrayNotHasKey('body', $row);
    }

    /**
     * Test a belongs-to contain with no match hydrates null on both paths.
     */
    public function testContainMissingBelongsToYieldsNull(): void
    {
        $this->collection->belongsTo('Authors');
        $query = fn() => $this->collection->find()
            ->contain(['Authors' => ['conditions' => ['Authors.name' => 'no-such-author-xyz']]])
            ->where(['Articles._id' => '000000000000000000000001']);

        $result = $query()->first();
        $this->assertNull($result->author);

        $row = $query()->hydrate(false)->first();
        $this->assertArrayHasKey('author', $row);
        $this->assertNull($row['author']);
    }

    /**
     * Test an empty has-many contain stays empty instead of defaulting.
     */
    public function testContainMissingHasManyStaysEmpty(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $articles->hasMany('Comments');

        $query = fn() => $articles->find()
            ->contain(['Comments' => ['conditions' => ['Comments.comment' => 'no-such-comment-xyz']]])
            ->where(['Articles._id' => '000000000000000000000003']);

        $result = $query()->first();
        $this->assertEmpty($result->get('comments'));

        $row = $query()->hydrate(false)->first();
        $this->assertTrue(!isset($row['comments']) || $row['comments'] === []);
    }

    /**
     * Test manual joins hydrate into documents on the hydrated path.
     */
    public function testManualJoinHydratesJoinAlias(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $results = $articles->find()
            ->join(['people' => 'comments'], function ($q): void {
                $q->where(fn($exp) => $exp->equalFields('Articles._id', 'people.article_id'));
            })
            ->orderBy(['Articles._id' => 'ASC'])
            ->toArray();

        $people = $results[0]->get('people');
        $this->assertInstanceOf(Document::class, $people);
        $this->assertSame('First Comment for First Article', $people->comment);
    }

    /**
     * Test a manual join matching a single row hydrates a single document.
     */
    public function testManualJoinSingleMatchHydratesDocument(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $results = $articles->find()
            ->join(['person' => 'authors'], function ($q): void {
                $q->where(fn($exp) => $exp->equalFields('Articles.author_id', 'person._id'));
            })
            ->orderBy(['Articles._id' => 'ASC'])
            ->toArray();

        $person = $results[0]->get('person');
        $this->assertTrue(
            $person instanceof Document || (is_array($person) && $person !== []),
            'Expected the joined author to hydrate.',
        );
        if (is_array($person)) {
            foreach ($person as $item) {
                $this->assertInstanceOf(Document::class, $item);
            }
        }
    }

    /**
     * Test numeric row keys fail loudly instead of hydrating.
     */
    public function testNumericRowKeyThrows(): void
    {
        $query = $this->collection->find('all');
        $results = new ResultSet([[0 => 'oops']], $query);

        $this->expectException(UnexpectedValueException::class);
        $results->toArray();
    }

    /**
     * Test a select-strategy contain hydrates through the external loader.
     */
    public function testSelectStrategyContainHydratedLoadsExternally(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags', ['strategy' => 'select']);

        $result = $articles->find()
            ->contain(['Tags'])
            ->where(['Articles._id' => '000000000000000000000001'])
            ->first();

        $this->assertNotNull($result);
        $tags = (array)$result->get('tags');
        $this->assertCount(2, $tags);
        $names = [];
        foreach ($tags as $tag) {
            $names[] = $tag instanceof Document ? $tag->name : $tag['name'];
        }
        $this->assertEqualsCanonicalizing(['tag1', 'tag2'], $names);
    }

    /**
     * Test innerJoinWith on a belongs-to-many filters without matching data.
     */
    public function testInnerJoinWithBelongsToManyHidesMatchingData(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $this->getCollectionLocator()->get('Tags');
        $this->getCollectionLocator()->get('ArticlesTags', ['collection' => 'articles_tags']);
        $articles->belongsToMany('Tags');

        $rows = $articles->find()
            ->innerJoinWith('Tags', fn($q) => $q->where(['Tags._id' => '000000000000000000000002']))
            ->hydrate(false)
            ->toArray();

        $this->assertCount(1, $rows);
        $this->assertSame('000000000000000000000001', $rows[0]['_id']);
        $this->assertArrayNotHasKey('_matchingData', $rows[0]);
    }
}
