<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Attribute;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Attribute\Document;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Document attribute class.
 */
#[CoversClass(Document::class)]
class DocumentAttributeTest extends TestCase
{
    /**
     * Test defaults leave the collection open with `_id` as primary key.
     *
     * @return void
     */
    public function testDefaults(): void
    {
        $attribute = new Document();

        $this->assertNull($attribute->collection());
        $this->assertSame('_id', $attribute->primaryKey());
        $this->assertNull($attribute->documentClass());
    }

    /**
     * Test explicit arguments are exposed via accessors.
     *
     * @return void
     */
    public function testExplicit(): void
    {
        $attribute = new Document(collection: 'users', primaryKey: 'uuid', documentClass: 'App\User');

        $this->assertSame('users', $attribute->collection());
        $this->assertSame('uuid', $attribute->primaryKey());
        $this->assertSame('App\User', $attribute->documentClass());
    }
}
