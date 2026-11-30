<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Mapping;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\ODM\Mapping\DocumentSchemaReader;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Dto\SchemaStatus;
use TestApp\Model\Document\Address;
use TestApp\Model\Document\BakeEmbeddedAddress;
use TestApp\Model\Document\SchemaReaderStubDocument;
use TestApp\Model\Document\UuidPrimaryItem;

/**
 * Minimal pinning tests for DocumentSchemaReader.
 *
 * Coordination doc 65 C1 notes a class+property attribute rework may reshape
 * this reader, so coverage here is intentionally shallow: field derivation,
 * collection-name fallback, explicit names and cache clearing via PUBLIC API
 * only.
 */
#[CoversClass(DocumentSchemaReader::class)]
class DocumentSchemaReaderTest extends TestCase
{
    /**
     * Clear the reader cache between tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        DocumentSchemaReader::clearCache();
    }

    /**
     * Fields derive from repeatable class-level `#[Field]` attributes.
     *
     * @return void
     */
    public function testFieldsFromClassAttributes(): void
    {
        $fields = DocumentSchemaReader::fields(BakeEmbeddedAddress::class);

        $this->assertSame(['type' => 'string', 'null' => false], $fields['street']);
        $this->assertSame(['type' => 'string', 'null' => false], $fields['city']);
    }

    /**
     * A class without `#[Field]` attributes reads as an empty map.
     *
     * @return void
     */
    public function testFieldsEmptyWithoutAttributes(): void
    {
        $this->assertSame([], DocumentSchemaReader::fields(Address::class));
    }

    /**
     * `#[Field]` entries covering nullable, enum and skipped empty names.
     *
     * @return void
     */
    public function testFieldsNullableEnumAndSkipped(): void
    {
        $fields = DocumentSchemaReader::fields(SchemaReaderStubDocument::class);

        $this->assertSame(['type' => 'string', 'null' => true], $fields['nickname']);
        $this->assertSame(
            ['type' => 'enum', 'null' => false, 'enumType' => SchemaStatus::class],
            $fields['status'],
        );
        $this->assertArrayNotHasKey('', $fields);
        $this->assertArrayNotHasKey('skipped', $fields);
    }

    /**
     * `read()` uses the `#[Document]` collection name and repeated reads hit the cache.
     *
     * @return void
     */
    public function testReadUsesDocumentCollectionAndCache(): void
    {
        $schema = DocumentSchemaReader::read(UuidPrimaryItem::class);

        $this->assertInstanceOf(CollectionSchema::class, $schema);
        $this->assertSame('uuid_primary_items', $schema->name());

        $first = DocumentSchemaReader::fields(UuidPrimaryItem::class);
        $second = DocumentSchemaReader::fields(UuidPrimaryItem::class);
        $this->assertSame($first, $second);
        $this->assertSame(['type' => 'uuid', 'null' => false], $first['id']);
    }

    /**
     * `read()` falls back to the tableized basename and honors an explicit name.
     *
     * @return void
     */
    public function testReadFallbackAndExplicitName(): void
    {
        $schema = DocumentSchemaReader::read(BakeEmbeddedAddress::class);
        $this->assertSame('bake_embedded_addresses', $schema->name());

        $named = DocumentSchemaReader::read(BakeEmbeddedAddress::class, 'users');
        $this->assertSame('users', $named->name());

        DocumentSchemaReader::clearCache();
        $fields = DocumentSchemaReader::fields(BakeEmbeddedAddress::class);
        $this->assertArrayHasKey('street', $fields);
    }
}
