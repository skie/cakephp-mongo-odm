<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Cake\Database\Expression\OrderClauseExpression;
use Cake\Datasource\Locator\LocatorInterface;
use Closure;
use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\Association\BelongsToMany;
use Crustum\Mongo\ODM\Association\HasMany;
use Crustum\Mongo\ODM\Association\HasOne;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Document;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use TestApp\Model\Collection\AuthorsCollection;
use TestApp\Model\Collection\TestCollection;
use TestApp\Model\Document\Author;
use TestPlugin\Model\Collection\CommentsCollection;

/**
 * Tests Association class
 *
 * @ported-from \Cake\Test\TestCase\ORM\AssociationTest
 */
#[CoversClass(Association::class)]
class AssociationTest extends TestCase
{
    /**
     * Fixtures to be loaded.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
        'plugin.Crustum/Mongo.Authors',
    ];

    /**
     * @var \TestApp\Model\Collection\TestCollection
     */
    protected $source;

    /**
     * @var \Cake\ORM\Association&\Mockery\MockInterface
     */
    protected $association;

    /**
     * Set up
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->source = new TestCollection();
        $config = [
            'className' => TestCollection::class,
            'foreignKey' => 'a_key',
            'conditions' => ['field' => 'value'],
            'dependent' => true,
            'joinType' => 'INNER',
            'propertyName' => 'associated',
        ];
        $this->association = Mockery::mock(
            Association::class . '[options,attachTo,joinCondition,cascadeDelete,isOwningSide,saveAssociated,eagerLoader,type]',
            ['Foo', $this->source, $config],
        )
            ->makePartial()
            ->shouldAllowMockingProtectedMethods()
            ->shouldIgnoreMissing();
    }

    /**
     * Tests that options acts as a callback where subclasses can add their own
     * initialization code based on the passed configuration array
     */
    public function testOptionsIsCalled(): void
    {
        $options = ['foo' => 'bar'];
        $this->association->shouldReceive('options')->once()->with($options);
        $this->association->__construct('Name', $this->source, $options);
    }

    /**
     * Test that _className property is set to alias when "className" config
     * if not explicitly set.
     */
    public function testSetttingClassNameFromAlias(): void
    {
        /** @var \Cake\ORM\Association&\Mockery\MockInterface $association */
        $association = Mockery::mock(
            Association::class . '[type,eagerLoader,cascadeDelete,isOwningSide,saveAssociated]',
            ['Foo', $this->source],
        )
            ->makePartial()
            ->shouldIgnoreMissing();
        $association->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);

        $this->assertSame('Foo', $association->getClassName());
    }

    /**
     * Tests that setClassName() succeeds before the target collection is resolved.
     */
    public function testSetClassNameBeforeTarget(): void
    {
        $this->assertSame(TestCollection::class, $this->association->getClassName());
        $this->assertSame($this->association, $this->association->setClassName(AuthorsCollection::class));
        $this->assertSame(AuthorsCollection::class, $this->association->getClassName());
    }

    /**
     * Tests that setClassName() fails after the target collection is resolved.
     */
    public function testSetClassNameAfterTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The class name `' . AuthorsCollection::class . "` doesn't match the target collection class name of");
        $this->association->getTarget();
        $this->association->setClassName(AuthorsCollection::class);
    }

    /**
     * Tests that setClassName() fails after the target collection is resolved.
     */
    public function testSetClassNameWithShortSyntaxAfterTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("The class name `Authors` doesn't match the target collection class name of");
        $this->association->getTarget();
        $this->association->setClassName('Authors');
    }

    /**
     * Tests that setClassName() succeeds if name equals target collection's class name.
     */
    public function testSetClassNameToTargetClassName(): void
    {
        $className = $this->association->getTarget()::class;
        $this->association->setClassName($className);
        $this->assertSame($className, $this->association->getClassName());
    }

    /**
     * Tests that setClassName() succeeds if the short name resolves to the target collection's class name.
     */
    public function testSetClassNameWithShortSyntaxToTargetClassName(): void
    {
        Configure::write('App.namespace', 'TestApp');

        $this->association->setClassName(AuthorsCollection::class);
        $className = $this->association->getTarget()::class;
        $this->assertSame(AuthorsCollection::class, $className);
        $this->association->setClassName('Authors');
        $this->assertSame('Authors', $this->association->getClassName());
    }

    /**
     * Tests that className() returns the correct (unnormalized) className
     */
    public function testClassNameUnnormalized(): void
    {
        $config = [
            'className' => 'Test',
        ];
        $this->association = Mockery::mock(
            Association::class . '[options,attachTo,joinCondition,cascadeDelete,isOwningSide,saveAssociated,eagerLoader,type]',
            ['Foo', $this->source, $config],
        )
            ->makePartial()
            ->shouldAllowMockingProtectedMethods()
            ->shouldIgnoreMissing();
        $this->association->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);

        $this->assertSame('Test', $this->association->getClassName());
    }

    /**
     * Tests that an exception is thrown when invalid target collection is fetched
     * from a registry.
     */
    public function testInvalidCollectionFetchedFromRegistry(): void
    {
        $this->expectException(DatabaseException::class);

        $config = [
            'className' => TestCollection::class,
        ];
        $this->association = Mockery::mock(
            Association::class . '[options,attachTo,joinCondition,cascadeDelete,isOwningSide,saveAssociated,eagerLoader,type]',
            ['Test', $this->source, $config],
        )
            ->makePartial()
            ->shouldAllowMockingProtectedMethods()
            ->shouldIgnoreMissing();
        $this->association->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);
        $this->association->setSource($this->getCollectionLocator()->get('Test'));

        $this->association->getTarget();
    }

    /**
     * Tests that a descendant collection could be fetched from a registry.
     */
    public function testTargetCollectionDescendant(): void
    {
        $this->getCollectionLocator()->get('Test', [
            'className' => TestCollection::class,
        ]);
        $className = BaseCollection::class;

        $config = [
            'className' => $className,
        ];
        $this->association = Mockery::mock(
            Association::class . '[options,attachTo,joinCondition,cascadeDelete,isOwningSide,saveAssociated,eagerLoader,type]',
            ['Test', $this->source, $config],
        )
            ->makePartial()
            ->shouldAllowMockingProtectedMethods()
            ->shouldIgnoreMissing();
        $this->association->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);

        $target = $this->association->getTarget();
        $this->assertInstanceOf($className, $target);
    }

    /**
     * Tests that cascadeCallbacks() returns the correct configured value
     */
    public function testSetCascadeCallbacks(): void
    {
        $this->assertFalse($this->association->getCascadeCallbacks());
        $this->assertSame($this->association, $this->association->setCascadeCallbacks(true));
        $this->assertTrue($this->association->getCascadeCallbacks());
    }

    /**
     * Tests the bindingKey method as a setter/getter
     */
    public function testSetBindingKey(): void
    {
        $this->assertSame($this->association, $this->association->setBindingKey('foo_id'));
        $this->assertSame('foo_id', $this->association->getBindingKey());
    }

    /**
     * Tests the bindingKey() method when called with its defaults
     */
    public function testBindingKeyDefault(): void
    {
        $this->source->setPrimaryKey(['_id', 'site_id']);
        $this->association
            ->shouldReceive('isOwningSide')
            ->once()
            ->andReturn(true);
        $result = $this->association->getBindingKey();
        $this->assertEquals(['_id', 'site_id'], $result);
    }

    /**
     * Tests the bindingKey() method when the association source is not the
     * owning side
     */
    public function testBindingDefaultNoOwningSide(): void
    {
        $target = new BaseCollection();
        $target->setPrimaryKey(['foo', 'site_id']);

        $this->association->setTarget($target);

        $this->association
            ->shouldReceive('isOwningSide')
            ->once()
            ->andReturn(false);
        $result = $this->association->getBindingKey();
        $this->assertEquals(['foo', 'site_id'], $result);
    }

    /**
     * Tests setForeignKey()
     */
    public function testSetForeignKey(): void
    {
        $this->assertSame('a_key', $this->association->getForeignKey());
        $this->assertSame($this->association, $this->association->setForeignKey('another_key'));
        $this->assertSame('another_key', $this->association->getForeignKey());
    }

    /**
     * Tests setConditions()
     */
    public function testSetConditions(): void
    {
        $this->assertEquals(['field' => 'value'], $this->association->getConditions());
        $conds = ['another_key' => 'another value'];
        $this->assertSame($this->association, $this->association->setConditions($conds));
        $this->assertEquals($conds, $this->association->getConditions());
    }

    /**
     * Tests that canBeJoined() returns the correct configured value
     *
     * ODM has no SQL join strategy; Mongo documents are linked via
     * lookup/select/embed pipelines, so associations can never be "joined".
     */
    public function testCanBeJoined(): void
    {
        $this->assertFalse($this->association->canBeJoined());
    }

    /**
     * Tests that setTarget()
     */
    public function testSetTarget(): void
    {
        $collection = $this->association->getTarget();
        $this->assertInstanceOf(TestCollection::class, $collection);

        $other = new BaseCollection();
        $this->assertSame($this->association, $this->association->setTarget($other));
        $this->assertSame($other, $this->association->getTarget());
    }

    /**
     * Tests that target() returns the correct BaseCollection object for plugins
     */
    public function testTargetPlugin(): void
    {
        $this->loadPlugins(['TestPlugin']);
        $config = [
            'className' => 'TestPlugin.Comments',
            'foreignKey' => 'a_key',
            'conditions' => ['field' => 'value'],
            'dependent' => true,
            'joinType' => 'INNER',
        ];

        $this->association = Mockery::mock(
            Association::class . '[type,eagerLoader,cascadeDelete,isOwningSide,saveAssociated]',
            ['ThisAssociationName', $this->source, $config],
        )
            ->makePartial()
            ->shouldIgnoreMissing();
        $this->association->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);

        $collection = $this->association->getTarget();
        $this->assertInstanceOf(CommentsCollection::class, $collection);

        $this->assertTrue(
            $this->getCollectionLocator()->exists('TestPlugin.ThisAssociationName'),
            'The association class will use this registry key',
        );
        $this->assertFalse($this->getCollectionLocator()->exists('TestPlugin.Comments'), 'The association class will NOT use this key');
        $this->assertFalse($this->getCollectionLocator()->exists('Comments'), 'Should also not be set');
        $this->assertFalse($this->getCollectionLocator()->exists('ThisAssociationName'), 'Should also not be set');

        $plugin = $this->getCollectionLocator()->get('TestPlugin.ThisAssociationName');
        $this->assertSame($collection, $plugin, 'Should be an instance of TestPlugin.Comments');
        $this->assertSame('TestPlugin.ThisAssociationName', $collection->getRegistryAlias());
        $this->assertSame('comments', $collection->getCollection());
        $this->assertSame('ThisAssociationName', $collection->getAlias());
        $this->clearPlugins();
    }

    /**
     * Tests that source() returns the correct BaseCollection object
     */
    public function testSetSource(): void
    {
        $collection = $this->association->getSource();
        $this->assertSame($this->source, $collection);

        $other = new BaseCollection();
        $this->assertSame($this->association, $this->association->setSource($other));
        $this->assertSame($other, $this->association->getSource());
    }

    /**
     * Tests property method
     */
    public function testSetProperty(): void
    {
        $this->assertSame('associated', $this->association->getProperty());
        $this->assertSame($this->association, $this->association->setProperty('thing'));
        $this->assertSame('thing', $this->association->getProperty());
    }

    /**
     * Test that warning is shown if property name clashes with collection field.
     */
    public function testPropertyNameClash(): void
    {
        $this->expectWarningMessageMatches('/^Association property name `foo` clashes with field of same name of collection `test`/', function (): void {
            $this->source->setSchemaFromArray(['foo' => ['type' => 'string']]);
            $this->association->setProperty('foo');
            $this->association->getProperty('foo');
        });
    }

    /**
     * Tests strategy method
     *
     * ODM strategies are select/lookup/embed; the SQL join/subquery strategies
     * have no Mongo equivalent.
     */
    public function testSetStrategy(): void
    {
        $this->assertSame('select', $this->association->getStrategy());

        $this->association->setStrategy('lookup');
        $this->assertSame('lookup', $this->association->getStrategy());

        $this->association->setStrategy('embed');
        $this->assertSame('embed', $this->association->getStrategy());
    }

    /**
     * Tests that providing an invalid strategy throws an exception
     */
    public function testInvalidStrategy(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->association->setStrategy('anotherThing');
    }

    /**
     * Tests test setFinder() method
     */
    public function testSetFinderMethod(): void
    {
        $this->assertSame('all', $this->association->getFinder());
        $this->assertSame($this->association, $this->association->setFinder('published'));
        $this->assertSame('published', $this->association->getFinder());
    }

    /**
     * Tests that `finder` is a valid option for the association constructor
     */
    public function testFinderInConstructor(): void
    {
        $config = [
            'className' => TestCollection::class,
            'foreignKey' => 'a_key',
            'conditions' => ['field' => 'value'],
            'dependent' => true,
            'joinType' => 'INNER',
            'finder' => 'published',
        ];
        $assoc = Mockery::mock(
            Association::class . '[type,eagerLoader,cascadeDelete,isOwningSide,saveAssociated]',
            ['Foo', $this->source, $config],
        )
            ->makePartial()
            ->shouldIgnoreMissing();
        $assoc->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);
        $this->assertSame('published', $assoc->getFinder());
    }

    public function testCustomFinderWithTypedArgs(): void
    {
        $this->association->setFinder('publishedWithArgOnly');
        $this->assertEquals(
            ['this' => 'custom'],
            $this->association->find(null, 'custom')->getOptions(),
        );
        $this->assertEquals(
            ['what' => 'custom', 'this' => 'custom'],
            $this->association->find(null, what: 'custom')->getOptions(),
        );
        $this->assertEquals(
            ['what' => 'custom', 'this' => 'custom'],
            $this->association->find(what: 'custom')->getOptions(),
        );
    }

    /**
     * Tests that `locator` is a valid option for the association constructor
     */
    public function testLocatorInConstructor(): void
    {
        $locator = Mockery::mock(LocatorInterface::class);
        $config = [
            'className' => TestCollection::class,
            'collectionLocator' => $locator,
        ];
        $assoc = Mockery::mock(
            Association::class . '[type,eagerLoader,cascadeDelete,isOwningSide,saveAssociated]',
            ['Foo', $this->source, $config],
        )
            ->makePartial()
            ->shouldIgnoreMissing();
        $assoc->shouldReceive('type')
            ->byDefault()
            ->andReturn(Association::MANY_TO_ONE);
        $this->assertEquals($locator, $assoc->getCollectionLocator());
    }

    /**
     * Tests that base cascadeDelete() does nothing when the association is
     * neither dependent nor nullifying.
     */
    public function testCascadeDeleteSkipsWhenNotDependent(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $before = $articles->find()->count();

        $association = $this->newBaseAssociation([
            'target' => $articles,
            'foreignKey' => 'author_id',
            'bindingKey' => '_id',
            'dependent' => false,
            'onDelete' => 'restrict',
        ]);

        $document = new Document(['_id' => '000000000000000000000001']);
        $this->assertTrue($association->cascadeDelete($document));
        $this->assertSame($before, $articles->find()->count());
    }

    /**
     * Tests that base cascadeDelete() removes dependent target documents.
     */
    public function testCascadeDeleteDependentCascade(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');

        $association = $this->newBaseAssociation([
            'target' => $articles,
            'foreignKey' => 'author_id',
            'bindingKey' => '_id',
            'dependent' => true,
        ]);

        $document = new Document(['_id' => '000000000000000000000001']);
        $this->assertTrue($association->cascadeDelete($document));

        $this->assertSame(0, $articles->find()->where(['author_id' => '000000000000000000000001'])->count());
        $this->assertSame(1, $articles->find()->count(), 'Unrelated article must remain.');
    }

    /**
     * Tests that base cascadeDelete() nullifies the foreign key when the
     * association is not dependent.
     */
    public function testCascadeDeleteNullify(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');

        $association = $this->newBaseAssociation([
            'target' => $articles,
            'foreignKey' => 'author_id',
            'bindingKey' => '_id',
        ]);

        $document = new Document(['_id' => '000000000000000000000001']);
        $this->assertTrue($association->cascadeDelete($document));

        $this->assertSame(3, $articles->find()->count(), 'No article must be deleted.');
        $this->assertNull($articles->get('000000000000000000000001')->author_id);
        $this->assertNull($articles->get('000000000000000000000003')->author_id);
        $this->assertSame('000000000000000000000003', $articles->get('000000000000000000000002')->author_id);
    }

    /**
     * Tests that base cascadeDelete() does nothing when the source document
     * has no binding key value.
     */
    public function testCascadeDeleteMissingBindingValue(): void
    {
        $articles = $this->getCollectionLocator()->get('Articles');
        $before = $articles->find()->count();

        $association = $this->newBaseAssociation([
            'target' => $articles,
            'foreignKey' => 'author_id',
            'bindingKey' => '_id',
            'dependent' => true,
        ]);

        $document = new Document(['name' => 'unsaved']);
        $this->assertTrue($association->cascadeDelete($document));
        $this->assertSame($before, $articles->find()->count());
    }

    /**
     * Parent-column fields that sanitize to the same `let` name must still
     * bind to distinct variables (nested `a.b` vs flat `a_b`).
     */
    public function testSubPipelineParentScopeKeepsCollidingFieldsDistinct(): void
    {
        $this->source->setAlias('Articles');
        $options = [
            'conditions' => [
                '$expr' => ['$eq' => ['$Articles.a.b', '$Articles.a_b']],
            ],
        ];

        $method = new ReflectionMethod($this->association, 'subPipelineParentScope');
        [$subOptions, $let] = $method->invoke($this->association, $options);

        $this->assertCount(2, $let);
        $this->assertSame(['$a.b', '$a_b'], array_values($let));
        $this->assertSame(
            ['$expr' => ['$eq' => ['$$parent_0', '$$parent_1']]],
            $subOptions['conditions'],
        );
    }

    /**
     * Tests the documentClass setter/getter round-trip.
     */
    public function testSetDocumentClassRoundTrip(): void
    {
        $this->assertSame(Document::class, $this->association->getDocumentClass());
        $this->assertSame($this->association, $this->association->setDocumentClass(Author::class));
        $this->assertSame(Author::class, $this->association->getDocumentClass());
    }

    /**
     * Tests the onDelete setter/getter round-trip.
     */
    public function testSetOnDeleteRoundTrip(): void
    {
        $this->assertSame('cascade', $this->association->getOnDelete());
        $this->assertSame($this->association, $this->association->setOnDelete('restrict'));
        $this->assertSame('restrict', $this->association->getOnDelete());
        $this->association->setOnDelete('nullify');
        $this->assertSame('nullify', $this->association->getOnDelete());
    }

    /**
     * Tests the joinType setter/getter round-trip.
     */
    public function testSetJoinTypeRoundTrip(): void
    {
        $this->assertSame('INNER', $this->association->getJoinType());
        $this->assertSame($this->association, $this->association->setJoinType('LEFT'));
        $this->assertSame('LEFT', $this->association->getJoinType());
    }

    /**
     * Creates a minimal concrete association exercising the base implementations.
     *
     * The shared harness mocks out `saveAssociated()` and `isOwningSide()`, so a
     * dedicated subclass is used to reach the base behavior through public API.
     *
     * @param array<string, mixed> $options Association configuration.
     * @return \Crustum\Mongo\ODM\Association
     */
    protected function newBaseAssociation(array $options = []): Association
    {
        return new class ('FooBase', $this->source, $options + ['className' => TestCollection::class]) extends Association {
            public function type(): string
            {
                return Association::MANY_TO_ONE;
            }

            public function eagerLoader(array $options): Closure
            {
                return static fn(): array => [];
            }

            public function buildPipeline(array $options = []): array
            {
                return [];
            }
        };
    }

    /**
     * Creates fixture-free source/target collections for offline pipeline assertions.
     *
     * No query is ever executed, so no Mongo fixtures or cleanup are needed.
     *
     * @return array{0: \Crustum\Mongo\ODM\BaseCollection, 1: \Crustum\Mongo\ODM\BaseCollection}
     */
    protected function newPipelineCollections(): array
    {
        $source = new BaseCollection(['alias' => 'AssocArticles', 'collection' => 'assoc_articles']);
        $source->setSchemaFromArray([
            '_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
        ]);
        $target = new BaseCollection(['alias' => 'Comments', 'collection' => 'comments']);
        $target->setSchemaFromArray([
            '_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'name' => ['type' => 'string'],
        ]);

        return [$source, $target];
    }

    /**
     * Finds the first pipeline stage for the given operator.
     *
     * @param array<int, array<string, mixed>> $pipeline Compiled pipeline stages.
     * @param string $operator Stage operator (e.g. `$match`).
     * @return mixed|null The stage value, or null when absent.
     */
    protected function findStage(array $pipeline, string $operator): mixed
    {
        foreach ($pipeline as $stage) {
            if (isset($stage[$operator])) {
                return $stage[$operator];
            }
        }

        return null;
    }

    /**
     * Extracts the `$lookup` sub-pipeline from compiled pipeline stages.
     *
     * @param array<int, array<string, mixed>> $pipeline Compiled pipeline stages.
     * @return array<int, array<string, mixed>>
     */
    protected function lookupSubPipeline(array $pipeline): array
    {
        foreach ($pipeline as $stage) {
            if (isset($stage['$lookup']['pipeline'])) {
                return $stage['$lookup']['pipeline'];
            }
        }

        return [];
    }

    /**
     * Tests that the base saveAssociated() is a no-op returning the document.
     */
    public function testBaseSaveAssociatedReturnsDocument(): void
    {
        $document = new Document(['title' => 'base']);
        $this->assertSame($document, $this->newBaseAssociation()->saveAssociated($document));
    }

    /**
     * Tests that the base isOwningSide() reports false.
     */
    public function testBaseIsOwningSideIsFalse(): void
    {
        $this->assertFalse($this->newBaseAssociation()->isOwningSide());
    }

    /**
     * Tests isOwningSide() across the concrete association types.
     */
    public function testIsOwningSideAcrossAssociationTypes(): void
    {
        $this->assertFalse((new BelongsTo('AssocBelongsTo', $this->source))->isOwningSide());
        $this->assertTrue((new HasOne('AssocHasOne', $this->source))->isOwningSide());
        $this->assertTrue((new HasMany('AssocHasMany', $this->source))->isOwningSide());
        $this->assertTrue((new BelongsToMany('AssocBelongsToMany', $this->source))->isOwningSide());
    }

    /**
     * Tests merging filter, projection, sort, and pipeline clauses from a surrogate query.
     */
    public function testMergeSurrogateIntoConfigFilterSortProjectionAndPipeline(): void
    {
        [, $target] = $this->newPipelineCollections();
        $assoc = $this->newBaseAssociation();

        $surrogate = $target->find()->where(['name' => 'mariano']);
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, []);
        $this->assertSame(['name' => 'mariano'], $options['conditions']);

        $surrogate = $target->find()->select(['name']);
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, []);
        $this->assertNotEmpty($options['fields']);

        $surrogate = $target->find()->select(['name'])->enableAutoFields();
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, []);
        $this->assertTrue($options['autoFields']);

        $surrogate = $target->find()->orderByAsc('name');
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, []);
        $this->assertSame($surrogate->clause('order'), $options['sort']);

        $surrogate = $target->find()->pipeline([['$match' => ['name' => 'mariano']]]);
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, []);
        $this->assertSame([['$match' => ['name' => 'mariano']]], $options['targetPipeline']);
    }

    /**
     * Tests that pre-existing fields/sort options survive the surrogate merge,
     * and that an empty surrogate leaves the options untouched.
     */
    public function testMergeSurrogateIntoConfigKeepsExistingFieldsAndSort(): void
    {
        [, $target] = $this->newPipelineCollections();
        $assoc = $this->newBaseAssociation();

        $surrogate = $target->find()->where(['name' => 'mariano']);
        $options = $assoc->mergeSurrogateIntoConfig($surrogate, ['fields' => ['title'], 'sort' => ['title' => 1]]);
        $this->assertSame(['title'], $options['fields']);
        $this->assertSame(['title' => 1], $options['sort']);
        $this->assertSame(['name' => 'mariano'], $options['conditions']);

        $plain = $assoc->mergeSurrogateIntoConfig($target->find(), []);
        $this->assertArrayNotHasKey('fields', $plain);
        $this->assertArrayNotHasKey('sort', $plain);
        $this->assertArrayNotHasKey('targetPipeline', $plain);
        $this->assertArrayNotHasKey('autoFields', $plain);
    }

    /**
     * Tests that formatting is skipped without result formatters or a property path.
     */
    public function testFormatAssociationResultsEarlyReturnWithoutFormatters(): void
    {
        [, $target] = $this->newPipelineCollections();
        $assoc = $this->newBaseAssociation();

        $query = $target->find();
        $assoc->formatAssociationResults($query, $target->find(), ['propertyPath' => 'comment']);
        $this->assertSame([], $query->getResultFormatters());

        $withFormatter = $target->find();
        $withFormatter->formatResults(static fn($results) => $results);

        $plain = $target->find();
        $assoc->formatAssociationResults($plain, $withFormatter, []);
        $this->assertSame([], $plain->getResultFormatters());
    }

    /**
     * Tests that a non-query formatterQuery falls back to the source query.
     */
    public function testFormatAssociationResultsFallsBackToQueryFormatter(): void
    {
        [, $target] = $this->newPipelineCollections();
        $assoc = $this->newBaseAssociation();

        $query = $target->find();
        $surrogate = $target->find();
        $surrogate->formatResults(static fn($results) => $results);

        $assoc->formatAssociationResults($query, $surrogate, [
            'propertyPath' => 'comment',
            'formatterQuery' => 'not-a-query',
        ]);
        $this->assertCount(1, $query->getResultFormatters());
    }

    /**
     * Tests string and array sort shapes through the lookup sub-pipeline.
     */
    public function testNormalizeSortStringAndArrayShapes(): void
    {
        [$source, $target] = $this->newPipelineCollections();

        $cases = [
            ['title DESC', ['title' => -1]],
            ['title', ['title' => 1]],
            [['title' => 'DESC'], ['title' => -1]],
            [['title' => 'asc'], ['title' => 1]],
            [['title' => -1], ['title' => -1]],
            [['title'], ['title' => 1]],
        ];
        foreach ($cases as [$sort, $expected]) {
            $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
            $sub = $this->lookupSubPipeline($assoc->buildPipeline(['sort' => $sort]));
            $this->assertSame($expected, $this->findStage($sub, '$sort'));
        }
    }

    /**
     * Tests closure and OrderClauseExpression sort shapes through the lookup sub-pipeline.
     */
    public function testNormalizeSortClosureAndOrderClauseShapes(): void
    {
        [$source, $target] = $this->newPipelineCollections();

        $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $sub = $this->lookupSubPipeline($assoc->buildPipeline([
            'sort' => static fn(): array => ['title' => 'DESC'],
        ]));
        $this->assertSame(['title' => -1], $this->findStage($sub, '$sort'));

        $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $sub = $this->lookupSubPipeline($assoc->buildPipeline([
            'sort' => new OrderClauseExpression('title', 'DESC'),
        ]));
        $this->assertSame(['title' => -1], $this->findStage($sub, '$sort'));
    }

    /**
     * Tests that closure association conditions bypass the pipeline condition merge.
     */
    public function testMergePipelineConditionsWithClosureConditions(): void
    {
        [$source, $target] = $this->newPipelineCollections();
        $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $assoc->setConditions(static fn($exp) => $exp);

        $pipeline = $assoc->buildPipeline([]);
        $this->assertNotEmpty($pipeline);
        $this->assertNull($this->findStage($this->lookupSubPipeline($pipeline), '$match'));
    }

    /**
     * Tests that association conditions merge with per-call conditions in the pipeline.
     */
    public function testMergePipelineConditionsMergesAssociationAndCallConditions(): void
    {
        [$source, $target] = $this->newPipelineCollections();
        $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $assoc->setConditions(['published' => 'Y']);

        $sub = $this->lookupSubPipeline($assoc->buildPipeline(['conditions' => ['name' => 'mariano']]));
        $this->assertSame(
            ['published' => 'Y', 'name' => 'mariano'],
            $this->findStage($sub, '$match'),
        );
    }

    /**
     * Tests alias stripping, logical groups, and list values in pipeline conditions.
     */
    public function testNormalizePipelineConditionsShapes(): void
    {
        [$source, $target] = $this->newPipelineCollections();
        $assoc = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $sub = $this->lookupSubPipeline($assoc->buildPipeline(['conditions' => [
            'Comments.title' => 'cake',
            'OR' => [['name' => 'a'], ['published' => 'Y']],
            'tag' => ['x', 'y'],
        ]]));
        $this->assertSame(
            [
                'title' => 'cake',
                'OR' => [['name' => 'a'], ['published' => 'Y']],
                'tag' => ['x', 'y'],
            ],
            $this->findStage($sub, '$match'),
        );
    }

    /**
     * Tests the unwind null-preservation flag across join option combinations.
     */
    public function testUnwindPreservesNullCombinations(): void
    {
        [$source, $target] = $this->newPipelineCollections();

        $default = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $this->assertTrue($this->unwindPreservesNullFlag($default->buildPipeline([])));

        $inner = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $inner->setJoinType('INNER');
        $this->assertFalse($this->unwindPreservesNullFlag($inner->buildPipeline([])));

        $matching = new HasOne('Comments', $source, ['target' => $target, 'foreignKey' => false]);
        $this->assertFalse($this->unwindPreservesNullFlag($matching->buildPipeline(['matching' => true])));
        $this->assertTrue($this->unwindPreservesNullFlag($matching->buildPipeline(['matching' => true, 'joinType' => 'LEFT'])));
        $this->assertFalse($this->unwindPreservesNullFlag($matching->buildPipeline(['matching' => true, 'joinType' => 'INNER'])));
        $this->assertTrue($this->unwindPreservesNullFlag($matching->buildPipeline(['negateMatch' => true])));
    }

    /**
     * Reads the `preserveNullAndEmptyArrays` unwind flag from compiled stages.
     *
     * @param array<int, array<string, mixed>> $pipeline Compiled pipeline stages.
     * @return bool|null The flag value, or null when no `$unwind` stage exists.
     */
    protected function unwindPreservesNullFlag(array $pipeline): ?bool
    {
        $unwind = $this->findStage($pipeline, '$unwind');

        return $unwind['preserveNullAndEmptyArrays'] ?? null;
    }
}
