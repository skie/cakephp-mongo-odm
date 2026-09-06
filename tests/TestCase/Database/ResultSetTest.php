<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\ResultSet;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Database ResultSet buffering.
 *
 * Mongo cursors are single-pass iterators: without buffering, combining
 * `first()` / `count()` / `toArray()` on one result set fails with
 * "Cannot rewind a generator that was already run".
 */
#[CoversClass(ResultSet::class)]
class ResultSetTest extends TestCase
{
    /**
     * Terminals can be combined on one single-pass result set.
     *
     * @return void
     */
    public function testFirstCountToArrayOnSinglePassRows(): void
    {
        $rows = static function (): Generator {
            yield ['a' => 1];
            yield ['a' => 2];
        };
        $results = new ResultSet($rows());

        $this->assertSame(['a' => 1], $results->first());
        $this->assertSame(2, $results->count());
        $this->assertSame([['a' => 1], ['a' => 2]], $results->toArray());
    }
}
