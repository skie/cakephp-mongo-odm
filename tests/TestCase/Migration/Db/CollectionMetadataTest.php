<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\CollectionMetadata;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\CollectionMetadata value object.
 */
#[CoversClass(CollectionMetadata::class)]
class CollectionMetadataTest extends TestCase
{
    /**
     * Test metadata keeps name and options.
     *
     * @return void
     */
    public function testKeepsNameAndOptions(): void
    {
        $metadata = new CollectionMetadata('articles', ['capped' => true]);

        $this->assertSame('articles', $metadata->name);
        $this->assertSame(['capped' => true], $metadata->options);
    }

    /**
     * Test empty name throws like upstream TableMetadata.
     *
     * @return void
     */
    public function testRejectsEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CollectionMetadata('');
    }
}
