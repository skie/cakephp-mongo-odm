<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\OuterRef;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

use function Crustum\Mongo\Database\Expression\outerRef;

/**
 * Tests the OuterRef marker and the outerRef() function.
 */
#[CoversClass(OuterRef::class)]
#[CoversFunction('Crustum\Mongo\Database\Expression\outerRef')]
class OuterRefTest extends TestCase
{
    /**
     * Test the path is exposed as-is.
     *
     * @return void
     */
    public function testPath(): void
    {
        $ref = new OuterRef('_id');

        $this->assertSame('_id', $ref->path);
    }

    /**
     * Test the function builds the marker.
     *
     * @return void
     */
    public function testFunction(): void
    {
        $ref = outerRef('shop');

        $this->assertInstanceOf(OuterRef::class, $ref);
        $this->assertSame('shop', $ref->path);
    }

    /**
     * Test an empty path is rejected.
     *
     * @return void
     */
    public function testEmptyPathThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('non-empty field path');

        new OuterRef('   ');
    }

    /**
     * Test a `$`-prefixed path is rejected.
     *
     * @return void
     */
    public function testDollarPrefixThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bare field path');

        new OuterRef('$group');
    }
}
