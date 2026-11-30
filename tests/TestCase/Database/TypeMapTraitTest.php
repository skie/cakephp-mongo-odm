<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\TypeMap;
use Crustum\Mongo\Database\TypeMapTrait;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * Test case for TypeMapTrait
 */
#[CoversTrait(TypeMapTrait::class)]
class TypeMapTraitTest extends TestCase
{
    /**
     * Create a host object using the trait.
     *
     * @return object
     */
    protected function createHost(): object
    {
        return new class {
            use TypeMapTrait;
        };
    }

    /**
     * Test getTypeMap lazily creates a TypeMap
     *
     * @return void
     */
    public function testGetTypeMapCreatesDefault(): void
    {
        $host = $this->createHost();
        $this->assertInstanceOf(TypeMap::class, $host->getTypeMap());
        $this->assertSame($host->getTypeMap(), $host->getTypeMap());
    }

    /**
     * Test setTypeMap with an array creates a TypeMap
     *
     * @return void
     */
    public function testSetTypeMapWithArray(): void
    {
        $host = $this->createHost();
        $result = $host->setTypeMap(['created' => 'datetime']);
        $this->assertSame($host, $result);
        $this->assertSame('datetime', $host->getTypeMap()->type('created'));
    }

    /**
     * Test setTypeMap with a TypeMap instance
     *
     * @return void
     */
    public function testSetTypeMapWithInstance(): void
    {
        $host = $this->createHost();
        $map = new TypeMap(['title' => 'string']);
        $host->setTypeMap($map);
        $this->assertSame($map, $host->getTypeMap());
    }

    /**
     * Test setDefaultTypes and getDefaultTypes
     *
     * @return void
     */
    public function testSetAndGetDefaultTypes(): void
    {
        $host = $this->createHost();
        $result = $host->setDefaultTypes(['created' => 'datetime']);
        $this->assertSame($host, $result);
        $this->assertSame(['created' => 'datetime'], $host->getDefaultTypes());
    }
}
