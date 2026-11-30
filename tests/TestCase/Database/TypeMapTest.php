<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\TypeMap;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for TypeMap
 */
#[CoversClass(TypeMap::class)]
class TypeMapTest extends TestCase
{
    /**
     * Test constructor sets defaults
     *
     * @return void
     */
    public function testConstructWithDefaults(): void
    {
        $map = new TypeMap(['created' => 'datetime']);
        $this->assertSame(['created' => 'datetime'], $map->getDefaults());
    }

    /**
     * Test setDefaults replaces existing defaults
     *
     * @return void
     */
    public function testSetDefaults(): void
    {
        $map = new TypeMap(['created' => 'datetime']);
        $result = $map->setDefaults(['title' => 'string']);
        $this->assertSame($map, $result);
        $this->assertSame(['title' => 'string'], $map->getDefaults());
    }

    /**
     * Test addDefaults adds without overwriting existing keys
     *
     * @return void
     */
    public function testAddDefaults(): void
    {
        $map = new TypeMap(['created' => 'datetime']);
        $map->addDefaults(['created' => 'date', 'title' => 'string']);
        $this->assertSame(['created' => 'datetime', 'title' => 'string'], $map->getDefaults());
    }

    /**
     * Test setTypes and getTypes
     *
     * @return void
     */
    public function testSetAndGetTypes(): void
    {
        $map = new TypeMap();
        $result = $map->setTypes(['created' => 'time']);
        $this->assertSame($map, $result);
        $this->assertSame(['created' => 'time'], $map->getTypes());
    }

    /**
     * Test type prefers single-use types over defaults
     *
     * @return void
     */
    public function testType(): void
    {
        $map = new TypeMap(['created' => 'datetime']);
        $map->setTypes(['created' => 'time', 'views' => 'integer']);
        $this->assertSame('time', $map->type('created'));
        $this->assertSame('datetime', (new TypeMap(['created' => 'datetime']))->type('created'));
        $this->assertNull($map->type('missing'));
    }

    /**
     * Test type with integer column
     *
     * @return void
     */
    public function testTypeWithIntegerColumn(): void
    {
        $map = new TypeMap([0 => 'string']);
        $this->assertSame('string', $map->type(0));
        $this->assertNull($map->type(1));
    }

    /**
     * Test toArray merges single-use and default types
     *
     * @return void
     */
    public function testToArray(): void
    {
        $map = new TypeMap(['created' => 'datetime']);
        $map->setTypes(['views' => 'integer']);
        $this->assertSame(['views' => 'integer', 'created' => 'datetime'], $map->toArray());
    }
}
