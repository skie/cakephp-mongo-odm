<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Association;

use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\ODM\Association\DependentDeleteHelper;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Exercises the per-document cascade path of the dependent-delete helper.
 *
 * The scenarios mirror `HasManyTest::testCascadeDelete*` (same fixtures and
 * association setup): the runtime behavior is identical, but this class
 * carries `#[CoversClass(DependentDeleteHelper::class)]` so the helper lines
 * — not just the delegating association — are attributed coverage.
 */
#[CoversClass(DependentDeleteHelper::class)]
class DependentDeleteHelperTest extends TestCase
{
    /**
     * Fixtures
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
    ];

    /**
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected BaseCollection $authors;

    /**
     * Set up
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setAppNamespace('TestApp');

        $this->authors = $this->getCollectionLocator()->get('Authors', [
            'schema' => [
                '_id' => ['type' => 'objectid'],
                'name' => ['type' => 'string'],
                '_constraints' => [
                    'primary' => ['type' => 'primary', 'columns' => ['_id']],
                ],
            ],
        ]);
    }

    /**
     * Tear down
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->getCollectionLocator()->clear();

        parent::tearDown();
    }

    /**
     * Builds the Articles target collection.
     *
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    protected function articles(): BaseCollection
    {
        $articles = new BaseCollection([
            'alias' => 'Articles',
            'collection' => 'articles',
            'connection' => ConnectionManager::get('test_mongo'),
        ]);
        $articles->setSchemaFromArray([
            '_id' => ['type' => 'objectid'],
            'title' => ['type' => 'string'],
            'author_id' => ['type' => 'objectid'],
            '_constraints' => [
                'primary' => ['type' => 'primary', 'columns' => ['_id']],
            ],
        ]);

        return $articles;
    }

    /**
     * Test cascading delete with cascade callbacks deletes each document.
     *
     * @return void
     */
    public function testCascadeCallbacksDeletesEachDocument(): void
    {
        $articles = $this->articles();
        $association = new HasMany('Articles', $this->authors, [
            'dependent' => true,
            'target' => $articles,
            'conditions' => ['Articles.published' => 'Y'],
            'cascadeCallbacks' => true,
        ]);

        $author = new Document(['_id' => '000000000000000000000001', 'name' => 'mark']);
        $this->assertTrue($association->cascadeDelete($author));

        $query = $articles->find()->where(['author_id' => '000000000000000000000001']);
        $this->assertSame(0, $query->count(), 'Cleared related rows');

        $query = $articles->find()->where(['author_id' => '000000000000000000000003']);
        $this->assertSame(1, $query->count(), 'other records left behind');
    }

    /**
     * Test cascading delete with a rule preventing deletion fails.
     *
     * @return void
     */
    public function testCascadeCallbacksRuleFailure(): void
    {
        $articles = $this->articles();
        $association = new HasMany('Articles', $this->authors, [
            'dependent' => true,
            'target' => $articles,
            'cascadeCallbacks' => true,
        ]);
        $articles->getEventManager()->on('Collection.buildRules', function ($event, $rules): void {
            $rules->addDelete(fn(): false => false);
        });

        $author = new Document(['_id' => '000000000000000000000001', 'name' => 'mark']);
        $this->assertFalse($association->cascadeDelete($author));

        $matching = $articles->find()
            ->where(['Articles.author_id' => $author->getId()])
            ->all();
        $this->assertGreaterThan(0, count($matching));
    }

    /**
     * Test cascading delete is skipped when the association is not dependent.
     *
     * @return void
     */
    public function testSkipsWhenNotDependent(): void
    {
        $articles = $this->articles();
        $before = $articles->find()->where(['author_id' => '000000000000000000000001'])->count();
        $this->assertGreaterThan(0, $before);

        $association = new HasMany('Articles', $this->authors, [
            'target' => $articles,
            'dependent' => false,
        ]);

        $document = new Document(['_id' => '000000000000000000000001', 'name' => 'mark']);
        $this->assertTrue($association->cascadeDelete($document));
        $this->assertSame($before, $articles->find()->where(['author_id' => '000000000000000000000001'])->count());
    }

    /**
     * Test cascading delete is skipped when the document has no binding value.
     *
     * @return void
     */
    public function testSkipsWhenBindingKeyNull(): void
    {
        $articles = $this->articles();
        $before = $articles->find()->count();

        $association = new HasMany('Articles', $this->authors, [
            'target' => $articles,
            'dependent' => true,
        ]);

        $document = new Document(['name' => 'unsaved']);
        $this->assertTrue($association->cascadeDelete($document));
        $this->assertSame($before, $articles->find()->count());
    }
}
