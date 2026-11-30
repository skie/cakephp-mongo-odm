<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Attribute;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Attribute\Embedded;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Document\Address;
use TestApp\Model\Document\BakeEmbeddedAddress;
use TestApp\Model\Document\EmbeddedKeyStubDocument;

/**
 * Tests the Embedded attribute class.
 */
#[CoversClass(Embedded::class)]
class EmbeddedAttributeTest extends TestCase
{
    /**
     * Test defaults describe a single embedded document with no key hints.
     *
     * @return void
     */
    public function testDefaults(): void
    {
        $attribute = new Embedded();

        $this->assertFalse($attribute->many());
        $this->assertNull($attribute->key());
        $this->assertNull($attribute->documentClass());
        $this->assertNull($attribute->foreignKey());
    }

    /**
     * Test explicit arguments are exposed via accessors.
     *
     * @return void
     */
    public function testExplicit(): void
    {
        $attribute = new Embedded(
            many: true,
            key: 'addresses',
            documentClass: Address::class,
            foreignKey: 'parent_id',
        );

        $this->assertTrue($attribute->many());
        $this->assertSame('addresses', $attribute->key());
        $this->assertSame(Address::class, $attribute->documentClass());
        $this->assertSame('parent_id', $attribute->foreignKey());
    }

    /**
     * Test `localKey` overrides `key`.
     *
     * @return void
     */
    public function testLocalKeyOverridesKey(): void
    {
        $attribute = new Embedded(many: true, key: 'addresses', localKey: 'items');

        $this->assertSame('items', $attribute->key());
    }

    /**
     * Test `read()` returns null for classes without the attribute.
     *
     * @return void
     */
    public function testReadWithoutAttribute(): void
    {
        $this->assertNull(Embedded::read(Address::class));
    }

    /**
     * Test `read()` derives many/key and falls back to the tableized basename.
     *
     * @return void
     */
    public function testReadWithAttribute(): void
    {
        $this->assertSame(
            ['embedded' => true, 'many' => true, 'key' => 'addresses'],
            Embedded::read(BakeEmbeddedAddress::class),
        );

        $this->assertSame(
            ['embedded' => true, 'many' => false, 'key' => 'embedded_key_stub_documents'],
            Embedded::read(EmbeddedKeyStubDocument::class),
        );

        // Repeated reads hit the cache.
        $this->assertSame(
            Embedded::read(BakeEmbeddedAddress::class),
            Embedded::read(BakeEmbeddedAddress::class),
        );
    }
}
