<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Util;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Util\PhpArrayPrinter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the PhpArrayPrinter short-syntax rendering.
 *
 * Scalar formatting mirrors `MongoMigrationHelper::value()`: numbers stay
 * numeric, booleans lowercase, null renders as `null` (not `NULL`).
 */
#[CoversClass(PhpArrayPrinter::class)]
class PhpArrayPrinterTest extends TestCase
{
    /**
     * Test scalars render like the bake helper.
     *
     * @return void
     */
    public function testScalars(): void
    {
        $printer = new PhpArrayPrinter();

        $this->assertStringContainsString("'default' => null,", $printer->print(['default' => null]));
        $this->assertStringContainsString("'default' => 0,", $printer->print(['default' => 0]));
        $this->assertStringContainsString("'default' => true,", $printer->print(['default' => true]));
        $this->assertStringContainsString("'default' => 'pending',", $printer->print(['default' => 'pending']));
        $this->assertSame('[]', $printer->print([]));
    }
}
