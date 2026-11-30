<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\IndexDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\IndexDefinition value object.
 */
#[CoversClass(IndexDefinition::class)]
class IndexDefinitionTest extends TestCase
{
    /**
     * Test fromSpec normalizes a string key and computes the name.
     *
     * @return void
     */
    public function testFromSpecStringKey(): void
    {
        $definition = IndexDefinition::fromSpec('articles', 'email', ['unique' => true]);

        $this->assertSame('articles', $definition->collection);
        $this->assertSame('email_1', $definition->name);
        $this->assertSame(['email' => 1], $definition->key);
        $this->assertSame(['unique' => true], $definition->options);
    }

    /**
     * Test fromSpec normalizes a list key and keeps an explicit name.
     *
     * @return void
     */
    public function testFromSpecListKeyExplicitName(): void
    {
        $definition = IndexDefinition::fromSpec('articles', ['email'], ['name' => 'custom']);

        $this->assertSame('custom', $definition->name);
        $this->assertSame(['email' => 1], $definition->key);
    }

    /**
     * Test SQL-ish type unique coerces to unique true.
     *
     * @return void
     */
    public function testFromSpecCoercesTypeUnique(): void
    {
        $definition = IndexDefinition::fromSpec('articles', ['email' => 1], ['type' => 'unique']);

        $this->assertSame(['unique' => true], $definition->options);
    }

    /**
     * Test unknown option throws instead of passing through.
     *
     * @return void
     */
    public function testFromSpecRejectsUnknownOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"bogus" is not a valid index option.');

        IndexDefinition::fromSpec('articles', ['email' => 1], ['bogus' => true]);
    }

    /**
     * Test empty key throws.
     *
     * @return void
     */
    public function testFromSpecRejectsEmptyKey(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IndexDefinition::fromSpec('articles', [], []);
    }

    /**
     * Test toCreateOptions includes the name.
     *
     * @return void
     */
    public function testToCreateOptions(): void
    {
        $definition = IndexDefinition::fromSpec('articles', ['email' => 1], ['unique' => true]);

        $this->assertSame(
            ['name' => 'email_1', 'unique' => true],
            $definition->toCreateOptions(),
        );
    }

    /**
     * Test defaultIndexName covers directions and string keys.
     *
     * @return void
     */
    public function testDefaultIndexName(): void
    {
        $this->assertSame('email_-1', IndexDefinition::defaultIndexName(['email' => -1]));
        $this->assertSame('loc_2dsphere', IndexDefinition::defaultIndexName(['loc' => '2dsphere']));
    }
}
