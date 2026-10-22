<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Mapping;

use Crustum\Mongo\ODM\Attribute\Document as DocumentAttribute;
use Crustum\Mongo\ODM\Attribute\Field;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\ODM\Mapping\DocumentSchemaReader;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use DateTimeImmutable;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Document\DocumentWithProps;
use TestApp\Model\Enum\ArticleStatus;

// phpcs:ignoreFile - PHPCS barfs on property-hook syntax, same as the ported
// Cake `EntityWithConcretePropertiesTest`.
/**
 * Document schema reader test case.
 */
#[CoversClass(DocumentSchemaReader::class)]
class DocumentSchemaReaderTest extends TestCase
{
    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        DocumentSchemaReader::clearCache();
    }

    /**
     * Tests native type inference from declared properties.
     */
    public function testFieldsInfersNativeTypes(): void
    {
        $fields = DocumentSchemaReader::fields(DocumentWithProps::class);

        $this->assertSame('objectid', $fields['_id']['type']);
        $this->assertFalse($fields['_id']['null']);
        $this->assertSame('string', $fields['name']['type']);
        $this->assertFalse($fields['name']['null']);
        $this->assertSame('string', $fields['username']['type']);
        $this->assertTrue($fields['username']['null']);
        $this->assertSame('string', $fields['password']['type']);
        $this->assertTrue($fields['password']['null']);
        $this->assertSame('collection', $fields['articles']['type']);
        $this->assertTrue($fields['articles']['null']);
    }

    /**
     * Tests storage and infrastructure props never become schema fields.
     */
    public function testFieldsSkipsInfrastructureProperties(): void
    {
        $fields = DocumentSchemaReader::fields(DocumentWithProps::class);

        foreach (['embeddedParent', 'readOnly', 'dynamicFields', 'dirty', 'new', 'errors', 'original', 'hidden', 'virtual'] as $name) {
            $this->assertArrayNotHasKey($name, $fields, "`{$name}` must not be a schema field");
        }
    }

    /**
     * Tests scalar, BSON, date, enum, and untyped inference.
     */
    public function testFieldsInfersScalarAndBsonTypes(): void
    {
        $documentClass = new class extends Document {
            protected int $count;

            protected float $ratio;

            protected bool $active;

            protected UTCDateTime $created;

            protected Decimal128 $amount;

            protected DateTimeImmutable $at;

            protected ArticleStatus $status;

            protected $untyped;
        };

        $fields = DocumentSchemaReader::fields($documentClass::class);

        $this->assertSame('integer', $fields['count']['type']);
        $this->assertFalse($fields['count']['null']);
        $this->assertSame('float', $fields['ratio']['type']);
        $this->assertSame('boolean', $fields['active']['type']);
        $this->assertSame('date', $fields['created']['type']);
        $this->assertSame('decimal128', $fields['amount']['type']);
        $this->assertSame('date', $fields['at']['type']);
        $this->assertSame('enum', $fields['status']['type']);
        $this->assertArrayNotHasKey('enumType', $fields['status']);
        $this->assertSame('raw', $fields['untyped']['type']);
        $this->assertTrue($fields['untyped']['null']);
    }

    /**
     * Tests `#[Field]` on properties: rename, type override, flags.
     */
    public function testFieldsRespectsPropertyAttributes(): void
    {
        $documentClass = new class extends Document {
            #[Field(type: 'objectId', primaryKey: true)]
            protected ObjectId $_id;

            #[Field(name: 'title', type: 'string')]
            protected string $heading;

            #[Field(nullable: true)]
            protected string $note;

            #[Field(notSaved: true)]
            protected string $computed;

            #[Field(enumType: ArticleStatus::class)]
            protected ArticleStatus $status;
        };

        $fields = DocumentSchemaReader::fields($documentClass::class);

        $this->assertSame('objectId', $fields['_id']['type']);
        $this->assertTrue($fields['_id']['primaryKey']);
        $this->assertArrayHasKey('title', $fields);
        $this->assertArrayNotHasKey('heading', $fields);
        $this->assertTrue($fields['note']['null']);
        $this->assertTrue($fields['computed']['notSaved']);
        $this->assertSame('enum', $fields['status']['type']);
        $this->assertSame(ArticleStatus::class, $fields['status']['enumType']);
    }

    /**
     * Tests the property level wins over class-level attributes on conflict.
     */
    public function testPropertyLevelWinsOverClassLevel(): void
    {
        $document = new #[DocumentAttribute(collection: 'widgets')]
        #[Field(name: 'title', type: 'raw', nullable: true)]
        class extends Document {
            #[Field(type: 'string')]
            protected string $title;
        };

        $fields = DocumentSchemaReader::fields($document::class);

        $this->assertSame('string', $fields['title']['type']);
        $this->assertFalse($fields['title']['null']);
    }

    /**
     * Tests schema derivation never fires property hooks.
     */
    public function testFieldsDoesNotFireHooks(): void
    {
        $documentClass = new class extends Document {
            public static int $hookCalls = 0;

            protected string $title {
                set(string $value) {
                    static::$hookCalls++;
                    $this->title = $value;
                }
            }
        };

        DocumentSchemaReader::fields($documentClass::class);
        $this->assertSame(0, $documentClass::$hookCalls);

        $document = new ($documentClass::class)(['title' => 'hi']);
        $this->assertSame(1, $documentClass::$hookCalls);
        $this->assertSame('hi', $document->title);
    }

    /**
     * Tests read() builds a schema with the derived type map.
     */
    public function testReadBuildsSchema(): void
    {
        $schema = DocumentSchemaReader::read(DocumentWithProps::class, 'users');

        $this->assertSame('users', $schema->name());
        $this->assertSame('objectid', $schema->fieldType('_id'));
        $this->assertSame('string', $schema->fieldType('name'));
        $this->assertSame('collection', $schema->fieldType('articles'));
    }
}
