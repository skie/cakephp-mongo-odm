<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Type;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Type\AutoIncrementType;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for AutoIncrementType
 */
#[CoversClass(AutoIncrementType::class)]
class AutoIncrementTypeTest extends TestCase
{
    /**
     * Test newId() returns null (generation happens on save, not on convert).
     *
     * @return void
     */
    public function testNewId(): void
    {
        $type = new AutoIncrementType('autoincrement');

        $this->assertNull($type->newId());
    }

    /**
     * Test integer conversion still applies through the parent type.
     *
     * @return void
     */
    public function testToDatabase(): void
    {
        $type = new AutoIncrementType('autoincrement');
        $driver = $this->createStub(MongoDriver::class);

        $this->assertSame(123, $type->toDatabase('123', $driver));
    }
}
