<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\View\Helper;

use Bake\View\BakeView;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use Crustum\Mongo\View\Helper\MongoBakeHelper;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Collection\ArticlesCollection;

/**
 * MongoBakeHelperTest class
 *
 * Port of `Bake\Test\TestCase\View\Helper\BakeHelperTest` association extraction.
 */
#[CoversClass(MongoBakeHelper::class)]
class MongoBakeHelperTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\View\Helper\MongoBakeHelper
     */
    protected MongoBakeHelper $MongoBakeHelper;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setAppNamespace('TestApp');
        $this->MongoBakeHelper = new MongoBakeHelper(new BakeView(new ServerRequest(), new Response()));
    }

    /**
     * test extracting belongsTo
     *
     * @return void
     */
    public function testAliasExtractorBelongsTo(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);
        $result = $this->MongoBakeHelper->mongoAliasExtractor($collection, 'BelongsTo');
        $this->assertSame(['Authors'], $result);
    }

    /**
     * test extracting belongsToMany
     *
     * @return void
     */
    public function testAliasExtractorBelongsToMany(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);
        $result = $this->MongoBakeHelper->mongoAliasExtractor($collection, 'BelongsToMany');
        $this->assertSame(['Tags'], $result);
    }

    /**
     * test extracting aliases and filtering the hasMany aliases correctly based on belongsToMany
     *
     * @return void
     */
    public function testAliasExtractorFilteredHasMany(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);
        $result = $this->MongoBakeHelper->mongoAliasExtractor($collection, 'HasMany');
        $this->assertSame([], $result);
    }

    /**
     * `_id` primary keys bake as `getId()`; other keys keep property access.
     */
    public function testMongoIdAccess(): void
    {
        $this->assertSame('$comment->getId()', $this->MongoBakeHelper->mongoIdAccess('$comment'));
        $this->assertSame(
            '$comment->article->getId()',
            $this->MongoBakeHelper->mongoIdAccess('$comment->article', ['_id']),
        );
        $this->assertSame(
            '$item->uuid',
            $this->MongoBakeHelper->mongoIdAccess('$item', ['uuid']),
        );
    }

    /**
     * Field access uses `getId()` only for `_id`.
     */
    public function testMongoFieldAccess(): void
    {
        $this->assertSame('$tag->getId()', $this->MongoBakeHelper->mongoFieldAccess('$tag', '_id'));
        $this->assertSame('$tag->name', $this->MongoBakeHelper->mongoFieldAccess('$tag', 'name'));
    }

    /**
     * Unknown association types extract no aliases.
     *
     * @return void
     */
    public function testAliasExtractorUnknownType(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);

        $this->assertSame([], $this->MongoBakeHelper->mongoAliasExtractor($collection, 'Nope'));
        $this->assertSame([], $this->MongoBakeHelper->mongoAliasExtractor($collection, 'Form'));
    }

    /**
     * Column data comes straight from the collection schema.
     *
     * @return void
     */
    public function testMongoColumnData(): void
    {
        $schema = new CollectionSchema('articles');
        $schema->addColumn('title', ['type' => 'string']);

        $column = $this->MongoBakeHelper->mongoColumnData('title', $schema);

        $this->assertIsArray($column);
        $this->assertSame('string', $column['type'] ?? null);
        $this->assertNull($this->MongoBakeHelper->mongoColumnData('missing', $schema));
    }

    /**
     * Only `enum` columns support labels.
     *
     * @return void
     */
    public function testMongoEnumSupportsLabel(): void
    {
        $schema = new CollectionSchema('articles');
        $schema->setFieldType('status', 'enum');
        $schema->setFieldType('title', 'string');

        $this->assertTrue($this->MongoBakeHelper->mongoEnumSupportsLabel('status', $schema));
        $this->assertFalse($this->MongoBakeHelper->mongoEnumSupportsLabel('title', $schema));
    }

    /**
     * Fields are filtered by column type with optional limits.
     *
     * @return void
     */
    public function testMongoFilterFields(): void
    {
        $schema = new CollectionSchema('articles');
        $schema->setFieldType('title', 'string');
        $schema->setFieldType('payload', 'binary');
        $schema->setFieldType('body', 'string');

        $this->assertSame(
            ['title', 'body'],
            array_values($this->MongoBakeHelper->mongoFilterFields(
                ['title', 'payload', 'body'],
                $schema,
            )),
        );

        $this->assertSame(
            ['title'],
            array_values($this->MongoBakeHelper->mongoFilterFields(
                ['title', 'payload', 'body'],
                $schema,
                null,
                1,
            )),
        );

        $this->assertSame(
            [],
            array_values($this->MongoBakeHelper->mongoFilterFields(
                ['payload'],
                $schema,
                null,
                0,
                ['binary', 'string'],
            )),
        );
    }

    /**
     * Tree behavior drops the nested-set columns.
     *
     * @return void
     */
    public function testMongoFilterFieldsDropsTreeColumns(): void
    {
        $schema = new CollectionSchema('articles');
        $schema->setFieldType('title', 'string');
        $schema->setFieldType('lft', 'integer');
        $schema->setFieldType('rght', 'integer');

        $collection = Mockery::mock(ArticlesCollection::class)->makePartial();
        $collection->shouldReceive('hasBehavior')->with('Tree')->andReturn(true);

        try {
            $result = $this->MongoBakeHelper->mongoFilterFields(
                ['title', 'lft', 'rght'],
                $schema,
                $collection,
            );

            $this->assertSame(['title'], array_values($result));
        } finally {
            Mockery::close();
        }
    }

    /**
     * Association aliases resolve to the association name.
     *
     * @return void
     */
    public function testMongoGetAssociatedCollectionAlias(): void
    {
        $collection = $this->getCollectionLocator()->get('Articles', [
            'className' => ArticlesCollection::class,
        ]);

        $this->assertSame(
            'Authors',
            $this->MongoBakeHelper->mongoGetAssociatedCollectionAlias($collection, 'Authors'),
        );
    }
}
