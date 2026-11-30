<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Mapping;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\ODM\Mapping\DtoSchemaReader;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Dto\SchemaBuiltinsDto;
use TestApp\Dto\SchemaMappedDto;
use TestApp\Dto\SchemaMixedDto;
use TestApp\Dto\SchemaObjectsDto;
use TestApp\Dto\SchemaStatus;

/**
 * Tests the DtoSchemaReader class.
 */
#[CoversClass(DtoSchemaReader::class)]
class DtoSchemaReaderTest extends TestCase
{
    /**
     * Clear the reader cache between tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        DtoSchemaReader::clearCache();
    }

    /**
     * Test builtin types infer to TypeFactory names with nullability.
     *
     * @return void
     */
    public function testBuiltinInference(): void
    {
        $fields = DtoSchemaReader::fields(SchemaBuiltinsDto::class);

        $this->assertSame(['type' => 'string', 'null' => false], $fields['name']);
        $this->assertSame(['type' => 'integer', 'null' => false], $fields['age']);
        $this->assertSame(['type' => 'float', 'null' => false], $fields['score']);
        $this->assertSame(['type' => 'boolean', 'null' => false], $fields['active']);
        $this->assertSame(['type' => 'collection', 'null' => false], $fields['tags']);
        $this->assertSame(['type' => 'raw', 'null' => true], $fields['raw']);
        $this->assertSame(['type' => 'string', 'null' => true], $fields['nickname']);
    }

    /**
     * Test object types infer to BSON types.
     *
     * @return void
     */
    public function testObjectInference(): void
    {
        $fields = DtoSchemaReader::fields(SchemaObjectsDto::class);

        $expected = [
            'id' => 'objectid',
            'price' => 'decimal128',
            'created' => 'date',
            'updated' => 'date',
            'meta' => 'object',
        ];
        foreach ($expected as $name => $type) {
            $definition = $fields[$name];
            $this->assertIsArray($definition);
            $this->assertSame($type, $definition['type']);
        }
    }

    /**
     * Test `#[Field]` overrides for names, types and enums.
     *
     * @return void
     */
    public function testFieldOverrides(): void
    {
        $fields = DtoSchemaReader::fields(SchemaMappedDto::class);

        $this->assertArrayNotHasKey('id', $fields);
        $this->assertSame(['type' => 'objectid', 'null' => false], $fields['_id']);
        $this->assertSame(
            ['type' => 'enum', 'null' => false, 'enumType' => SchemaStatus::class],
            $fields['status'],
        );
        $this->assertSame(['type' => 'string', 'null' => false], $fields['title']);
    }

    /**
     * Test union and untyped parameters fall back to raw.
     *
     * @return void
     */
    public function testMixedInference(): void
    {
        $fields = DtoSchemaReader::fields(SchemaMixedDto::class);

        $this->assertSame(['type' => 'raw', 'null' => false], $fields['code']);
        $this->assertSame(['type' => 'raw', 'null' => true], $fields['anything']);
    }

    /**
     * Test paramNameMap remaps only renamed fields.
     *
     * @return void
     */
    public function testParamNameMap(): void
    {
        $this->assertSame(['_id' => 'id'], DtoSchemaReader::paramNameMap(SchemaMappedDto::class));
        $this->assertSame([], DtoSchemaReader::paramNameMap(SchemaBuiltinsDto::class));
        $this->assertSame(['_id' => 'id'], DtoSchemaReader::paramNameMap(SchemaMappedDto::class));
    }

    /**
     * Test repeated reads hit the cache.
     *
     * @return void
     */
    public function testCache(): void
    {
        $first = DtoSchemaReader::fields(SchemaBuiltinsDto::class);
        $second = DtoSchemaReader::fields(SchemaBuiltinsDto::class);

        $this->assertSame($first, $second);
    }

    /**
     * Test read() builds a CollectionSchema with a tableized name.
     *
     * @return void
     */
    public function testRead(): void
    {
        $schema = DtoSchemaReader::read(SchemaBuiltinsDto::class);

        $this->assertInstanceOf(CollectionSchema::class, $schema);
        $this->assertSame('schema_builtins_dtos', $schema->name());
    }

    /**
     * Test read() accepts an explicit collection name.
     *
     * @return void
     */
    public function testReadWithName(): void
    {
        $schema = DtoSchemaReader::read(SchemaBuiltinsDto::class, 'users');

        $this->assertSame('users', $schema->name());
    }
}
