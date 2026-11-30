<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Attribute;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Attribute\Field;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Field attribute class.
 */
#[CoversClass(Field::class)]
class FieldAttributeTest extends TestCase
{
    /**
     * Test defaults leave every accessor unset except nullability.
     *
     * @return void
     */
    public function testDefaults(): void
    {
        $attribute = new Field();

        $this->assertNull($attribute->name());
        $this->assertNull($attribute->type());
        $this->assertFalse($attribute->nullable());
        $this->assertFalse($attribute->primaryKey());
        $this->assertFalse($attribute->notSaved());
        $this->assertNull($attribute->enumType());
    }

    /**
     * Test explicit arguments are exposed via accessors.
     *
     * @return void
     */
    public function testExplicit(): void
    {
        $attribute = new Field(
            name: '_id',
            type: 'objectId',
            nullable: true,
            primaryKey: true,
            notSaved: true,
            enumType: 'App\Status',
        );

        $this->assertSame('_id', $attribute->name());
        $this->assertSame('objectId', $attribute->type());
        $this->assertTrue($attribute->nullable());
        $this->assertTrue($attribute->primaryKey());
        $this->assertTrue($attribute->notSaved());
        $this->assertSame('App\Status', $attribute->enumType());
    }
}
