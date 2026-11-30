<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Query;

use Cake\Datasource\RepositoryInterface;
use Cake\ORM\Table;
use Crustum\Mongo\Database\Expression\UpdateOperatorExpression;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\ODM\Query\DeleteQuery;
use Crustum\Mongo\ODM\Query\InsertQuery;
use Crustum\Mongo\ODM\Query\QueryFactory;
use Crustum\Mongo\ODM\Query\SelectQuery;
use Crustum\Mongo\ODM\Query\UnhydratedSelectQuery;
use Crustum\Mongo\ODM\Query\UpdateQuery;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\ArticlesCollection;

final class QueryTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
    ];

    public function testFactoryBindsRepositoryAndCollection(): void
    {
        $repository = $this->repository();
        $factory = new QueryFactory();

        $select = $factory->select($repository);
        $insert = $factory->insert($repository);
        $update = $factory->update($repository);
        $delete = $factory->delete($repository);

        self::assertInstanceOf(SelectQuery::class, $select);
        self::assertInstanceOf(InsertQuery::class, $insert);
        self::assertInstanceOf(UpdateQuery::class, $update);
        self::assertInstanceOf(DeleteQuery::class, $delete);
        self::assertSame('users', $select->getCollection());
        self::assertSame($repository, $select->getRepository());
    }

    public function testUnhydratedFactoryDisablesHydration(): void
    {
        $query = (new QueryFactory())->unhydratedSelect($this->repository());

        self::assertInstanceOf(UnhydratedSelectQuery::class, $query);
        self::assertFalse($query->isHydrationEnabled());
    }

    public function testFinderAndQueryOptionsAreComposable(): void
    {
        $query = (new QueryFactory())->select($this->repository());
        $query
            ->where(['active' => true])
            ->orderByDesc('created')
            ->limit(10)
            ->skip(2)
            ->pipeline([['$set' => ['seen' => true]]])
            ->options(['comment' => 'odm']);

        self::assertSame(['active' => true], $query->getBuilder()->getFilter());
        $compiled = $query->compile();
        $skip = array_find($compiled['pipeline'], static fn(array $stage): bool => array_key_exists('$skip', $stage));
        $limit = array_find($compiled['pipeline'], static fn(array $stage): bool => array_key_exists('$limit', $stage));
        self::assertIsArray($skip);
        self::assertIsArray($limit);
        self::assertSame(2, $skip['$skip']);
        self::assertSame(10, $limit['$limit']);
        self::assertSame('odm', $compiled['options']['comment']);
    }

    public function testInsertConvertsDocumentsToArrays(): void
    {
        $query = (new QueryFactory())->insert($this->repository());
        $query->values(new Document(['name' => 'Ada']));

        self::assertSame('Ada', $query->getValues()[0]['name']);
    }

    public function testUpdateSetWithDocument(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();
        $query->set(new Document(['title' => 'Set Title']));

        self::assertSame('Set Title', $query->getUpdate()['$set']['title']);
    }

    public function testUpdateSetMapWithOperatorExpression(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();
        $query->set(['views' => $query->func()->inc(2), 'title' => 'New']);

        $update = $query->getUpdate();
        self::assertSame(['views' => 2], $update['$inc']);
        self::assertSame('New', $update['$set']['title']);
    }

    public function testUpdateSetSingleFieldWithOperatorExpression(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();
        $query->set('views', $query->func()->inc(3));

        self::assertSame(['views' => 3], $query->getUpdate()['$inc']);
    }

    public function testUpdateSetUnsupportedOperatorThrows(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();

        $this->expectException(InvalidArgumentException::class);
        $query->set(['title' => new UpdateOperatorExpression('$set', 'x')]);
    }

    public function testUpdateSetResolvesExpressionValue(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();

        $expr = $query->func()->concat(['title' => 'identifier', '!']);
        $query->set(['computed' => $expr]);

        $set = $query->getUpdate()['$set'];
        self::assertSame(['$concat' => ['$title', '!']], $set['computed']);
    }

    public function testUpdateSetResolvesLiteralValue(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();
        $query->set(['flag' => ['$literal' => 'on']]);

        self::assertSame('on', $query->getUpdate()['$set']['flag']);
    }

    public function testUpdateSetResolvesSelectQueryConstant(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();

        $sub = $collection->find()->select(['one' => 1]);
        $query->set(['n' => $sub]);

        self::assertSame(1, $query->getUpdate()['$set']['n']);
    }

    public function testUpdateSetWithEmptySelectQueryThrows(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();

        $sub = $collection->find()->select([], true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('single constant or expression');
        $query->set(['n' => $sub]);
    }

    public function testUpdateExecutesAgainstLiveCollection(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $count = $collection->updateQuery()
            ->where(['title' => 'No Such Title'])
            ->set(['published' => 'N'])
            ->execute();

        self::assertSame(0, $count);
    }

    public function testUpdateSetNullValuePassesThrough(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->updateQuery();
        $query->set('title');

        self::assertSame(['title' => null], $query->getUpdate()['$set']);
    }

    public function testInsertBackfillsIdIntoDocument(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->insertQuery();

        $document = new Document(['title' => 'Backfill']);
        $query->values($document);

        $values = $query->getValues();
        self::assertArrayHasKey('_id', $values[0]);
        self::assertSame($values[0]['_id'], $document->get('_id'));
    }

    public function testInsertValuesManyBackfillsIds(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->insertQuery();
        $query->valuesMany([
            new Document(['title' => 'One']),
            ['title' => 'Two'],
        ]);

        $values = $query->getValues();
        self::assertCount(2, $values);
        self::assertArrayHasKey('_id', $values[0]);
        self::assertArrayHasKey('_id', $values[1]);
    }

    public function testInsertIntoFiltersColumns(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->insertQuery();
        $query->insert(['title'])->values(['title' => 'Kept', 'body' => 'Dropped']);

        $values = $query->getValues();
        self::assertSame(['title' => 'Kept'], $values[0]);
    }

    public function testInsertCompileCarriesDocuments(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $compiled = $collection->insertQuery()
            ->values(['title' => 'Live Insert', 'published' => 'Y'])
            ->compile();

        self::assertSame('insert', $compiled['type']);
        self::assertCount(1, $compiled['documents']);
        self::assertSame('Live Insert', $compiled['documents'][0]['title']);
    }

    public function testDeleteExecutesLiveAndCascadeAccessors(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->deleteQuery();

        self::assertFalse($query->isCascadeEnabled());
        self::assertSame($query, $query->cascade(true));
        self::assertTrue($query->isCascadeEnabled());
        self::assertSame($query, $query->cascade(false));

        $count = $query->where(['title' => 'No Such Title'])->execute();
        self::assertSame(0, $count);
    }

    public function testDeleteCompileCarriesFilter(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $compiled = $collection->deleteQuery()->where(['published' => 'Y'])->compile();

        self::assertSame('delete', $compiled['type']);
        self::assertSame(['published' => 'Y'], $compiled['filter']);
    }

    public function testCommonTraitRepositoryBinding(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->find();

        self::assertSame($collection, $query->getRepository());
        self::assertSame($query, $query->setRepository($collection));

        $this->expectException(InvalidArgumentException::class);
        $query->setRepository(new Table(['alias' => 'other']));
    }

    public function testCommonTraitFieldResolverStripsAlias(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $compiled = $collection->find()->where(['Articles.title' => 'First Article'])->compile();

        self::assertSame(['title' => 'First Article'], $compiled['filter']);
    }

    public function testCommonTraitAddDefaultTypes(): void
    {
        $collection = $this->getCollectionLocator()->get('AddTypesArticles', [
            'collection' => 'articles',
            'schema' => [
                'title' => ['type' => 'string'],
                '_id' => ['type' => 'string'],
            ],
        ]);
        $query = $collection->find()->addDefaultTypes();

        $defaults = $query->getTypeMap()->getDefaults();
        self::assertArrayHasKey('title', $defaults);
        self::assertArrayHasKey('AddTypesArticles.title', $defaults);
    }

    public function testCommonTraitFindAllAppliesOptions(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles');
        $query = $collection->find('all', limit: 2);

        self::assertSame(2, $query->clause('limit'));
    }

    public function testCommonTraitFindCustomFinder(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);
        $query = $collection->find('published');

        self::assertSame(['published' => 'Y'], $query->clause('where'));
    }

    /** @return \Cake\Datasource\RepositoryInterface */
    private function repository(): RepositoryInterface
    {
        return new BaseCollection(['alias' => 'users', 'registryAlias' => 'Users']);
    }
}
