<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Util;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Util\SchemaFields;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the SchemaFields BSON-to-canonical type mapping.
 */
#[CoversClass(SchemaFields::class)]
class SchemaFieldsTest extends TestCase
{
    /**
     * Test typeName maps every BSON spelling to a canonical type.
     *
     * @return void
     */
    public function testTypeName(): void
    {
        $this->assertSame('objectid', SchemaFields::typeName('objectId'));
        $this->assertSame('boolean', SchemaFields::typeName('bool'));
        $this->assertSame('integer', SchemaFields::typeName('int'));
        $this->assertSame('int64', SchemaFields::typeName('long'));
        $this->assertSame('float', SchemaFields::typeName('double'));
        $this->assertSame('decimal128', SchemaFields::typeName('decimal'));
        $this->assertSame('date', SchemaFields::typeName('date'));
        $this->assertSame('timestamp', SchemaFields::typeName('timestamp'));
        $this->assertSame('collection', SchemaFields::typeName('array'));
        $this->assertSame('hash', SchemaFields::typeName('object'));
        $this->assertSame('binary', SchemaFields::typeName('binData'));
        $this->assertSame('string', SchemaFields::typeName('whatever'));
    }
}
