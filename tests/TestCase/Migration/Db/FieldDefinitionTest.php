<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\FieldDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\FieldDefinition value object.
 */
#[CoversClass(FieldDefinition::class)]
class FieldDefinitionTest extends TestCase
{
    /**
     * Test fromOptions accepts known options and types.
     *
     * @return void
     */
    public function testFromOptions(): void
    {
        $definition = FieldDefinition::fromOptions('title', 'string', [
            'null' => true,
            'description' => 'Post title',
        ]);

        $this->assertSame('title', $definition->name);
        $this->assertSame('string', $definition->type);
        $this->assertTrue($definition->nullable);
        $this->assertSame('Post title', $definition->description);
    }

    /**
     * Test unknown option key throws instead of passing through silently.
     *
     * @return void
     */
    public function testFromOptionsRejectsUnknownOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"nul" is not a valid field option.');

        FieldDefinition::fromOptions('title', 'string', ['nul' => true]);
    }

    /**
     * Test numeric option key throws like upstream Column::setOptions().
     *
     * @return void
     */
    public function testFromOptionsRejectsNumericOption(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FieldDefinition::fromOptions('title', 'string', ['required']);
    }

    /**
     * Test unknown type throws instead of defaulting to string.
     *
     * @return void
     */
    public function testFromOptionsRejectsUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"strnig" is not a valid field type.');

        FieldDefinition::fromOptions('age', 'strnig', []);
    }

    /**
     * Test precision/scale pair maps to length pair.
     *
     * @return void
     */
    public function testFromOptionsPrecisionScale(): void
    {
        $definition = FieldDefinition::fromOptions('amount', 'decimal128', [
            'precision' => 6,
            'scale' => 3,
        ]);

        $this->assertSame([6, 3], $definition->length);
    }

    /**
     * Test toJsonSchemaProperty emits null union and extras.
     *
     * @return void
     */
    public function testToJsonSchemaProperty(): void
    {
        $definition = FieldDefinition::fromOptions('age', 'integer', [
            'null' => true,
            'enum' => [18, 21],
        ]);

        $this->assertSame(
            ['bsonType' => ['int', 'null'], 'enum' => [18, 21]],
            $definition->toJsonSchemaProperty(),
        );
    }

    /**
     * Test toJsonSchemaProperty without null stays scalar.
     *
     * @return void
     */
    public function testToJsonSchemaPropertyScalar(): void
    {
        $definition = FieldDefinition::fromOptions('author_id', 'objectid', []);

        $this->assertSame(
            ['bsonType' => 'objectId'],
            $definition->toJsonSchemaProperty(),
        );
    }

    /**
     * Test bsonType maps every canonical type.
     *
     * @return void
     */
    public function testBsonTypeMap(): void
    {
        $this->assertSame('objectId', FieldDefinition::bsonType('objectid'));
        $this->assertSame('objectId', FieldDefinition::bsonType('object_id'));
        $this->assertSame('int', FieldDefinition::bsonType('tinyinteger'));
        $this->assertSame('int', FieldDefinition::bsonType('autoincrement'));
        $this->assertSame('long', FieldDefinition::bsonType('int64'));
        $this->assertSame('double', FieldDefinition::bsonType('double'));
        $this->assertSame('decimal', FieldDefinition::bsonType('decimal'));
        $this->assertSame('bool', FieldDefinition::bsonType('bool'));
        $this->assertSame('date', FieldDefinition::bsonType('date_immutable'));
        $this->assertSame('timestamp', FieldDefinition::bsonType('timestamp'));
        $this->assertSame('binData', FieldDefinition::bsonType('bin_uuid'));
        $this->assertSame('binData', FieldDefinition::bsonType('vector_float32'));
        $this->assertSame('string', FieldDefinition::bsonType('uuid'));
        $this->assertSame('string', FieldDefinition::bsonType('nativeuuid'));
        $this->assertSame('object', FieldDefinition::bsonType('key'));
        $this->assertSame('object', FieldDefinition::bsonType('hash'));
        $this->assertSame('array', FieldDefinition::bsonType('collection'));
    }

    /**
     * Test toOptions round-trips the definition for action factories.
     *
     * @return void
     */
    public function testToOptions(): void
    {
        $definition = FieldDefinition::fromOptions('amount', 'decimal128', [
            'null' => true,
            'default' => 0,
            'precision' => 6,
            'scale' => 3,
            'required' => true,
            'description' => 'Total',
            'enum' => [1, 2],
            'items' => ['bsonType' => 'int'],
            'properties' => ['x' => ['bsonType' => 'string']],
        ]);

        $options = $definition->toOptions();

        $this->assertTrue($options['null']);
        $this->assertSame(0, $options['default']);
        $this->assertSame(6, $options['precision']);
        $this->assertSame(3, $options['scale']);
        $this->assertTrue($options['required']);
        $this->assertSame('Total', $options['description']);
        $this->assertSame([1, 2], $options['enum']);
        $this->assertSame(['bsonType' => 'int'], $options['items']);
        $this->assertSame(['x' => ['bsonType' => 'string']], $options['properties']);
    }
}
