<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\View\Helper;

use Bake\View\BakeView;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\View\Helper\MongoDocBlockHelper;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Model\Collection\AuthorsCollection;
use TestApp\Model\Document\Author;

/**
 * Tests the Mongo-aware DocBlock helper.
 */
#[CoversClass(MongoDocBlockHelper::class)]
class MongoDocBlockHelperTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\View\Helper\MongoDocBlockHelper
     */
    protected MongoDocBlockHelper $helper;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->helper = new MongoDocBlockHelper(new BakeView(new ServerRequest(), new Response()));
    }

    /**
     * @param string $type Mongo canonical type.
     * @param string $expected DocBlock type.
     * @return void
     */
    #[DataProvider('hintTypeProvider')]
    public function testColumnTypeToHintType(string $type, string $expected): void
    {
        $this->assertSame($expected, $this->helper->columnTypeToHintType($type));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function hintTypeProvider(): array
    {
        return [
            'objectid' => ['objectid', ObjectId::class],
            'id' => ['id', ObjectId::class],
            'string' => ['string', 'string'],
            'binary' => ['binary', 'string'],
            'uuid' => ['uuid', 'string'],
            'integer' => ['integer', 'int|float'],
            'int' => ['int', 'int|float'],
            'int64' => ['int64', 'int|float'],
            'float' => ['float', 'int|float'],
            'decimal128' => ['decimal128', 'string'],
            'boolean' => ['boolean', 'bool'],
            'bool' => ['bool', 'bool'],
            'date' => ['date', DateTime::class],
            'datetime' => ['datetime', DateTime::class],
            'timestamp' => ['timestamp', DateTime::class],
            'array' => ['array', 'array'],
            'collection' => ['collection', 'array'],
            'hash' => ['hash', 'array'],
            'object' => ['object', 'array'],
            'raw' => ['raw', 'mixed'],
            'unknown' => ['whatever', 'string'],
        ];
    }

    /**
     * Test association kinds map to nullable DocBlock types.
     *
     * @return void
     */
    public function testBuildEntityAssociationHintTypeMap(): void
    {
        $result = $this->helper->buildEntityAssociationHintTypeMap([
            'author' => ['kind' => 'association', 'type' => Author::class],
            'title' => ['kind' => 'column', 'type' => 'string'],
            'comments' => ['kind' => 'association', 'type' => '\TestApp\Model\Document\Comment'],
        ]);

        $this->assertSame(
            [
                'author' => '\TestApp\Model\Document\Author|null',
                'comments' => '\TestApp\Model\Document\Comment|null',
            ],
            $result,
        );
    }

    /**
     * Test collection annotations include association properties and methods.
     *
     * @return void
     */
    public function testBuildCollectionAnnotations(): void
    {
        $result = $this->helper->buildCollectionAnnotations(
            ['BelongsTo' => [['alias' => 'Authors']]],
            ['Authors' => ['targetFqn' => AuthorsCollection::class]],
            [],
            'Article',
            'TestApp',
        );

        $this->assertContains(
            '@property \TestApp\Model\Collection\AuthorsCollection&\Crustum\Mongo\ODM\Association\BelongsTo $Authors',
            $result,
        );
        $this->assertContains(
            '@method \TestApp\Model\Document\Article newEmptyDocument()',
            $result,
        );
        $this->assertCount(14, $result);
    }

    /**
     * Test associations without info and unknown behaviors are handled.
     *
     * @return void
     */
    public function testBuildCollectionAnnotationsSkipsUnknown(): void
    {
        $result = $this->helper->buildCollectionAnnotations(
            ['HasMany' => [['alias' => 'Comments']]],
            [],
            ['Missing' => []],
            'Article',
            'TestApp',
        );

        $this->assertNotContains(
            '@property \TestApp\Model\Collection\CommentsCollection&\Crustum\Mongo\ODM\Association\HasMany $Comments',
            $result,
        );
        $this->assertContains(
            '@mixin \Crustum\Mongo\ODM\Behavior\MissingBehavior',
            $result,
        );
        $this->assertCount(14, $result);
    }
}
