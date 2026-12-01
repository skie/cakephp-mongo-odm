<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\NonDuplicableStageList;
use Crustum\Mongo\Database\Aggregation\ValidStageList;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;

/**
 * Tests the stage operator catalogs.
 */
#[CoversClass(NonDuplicableStageList::class)]
#[CoversClass(ValidStageList::class)]
class StageListTest extends TestCase
{
    /**
     * Test known stages are reported as valid.
     *
     * @return void
     */
    public function testValidStages(): void
    {
        $this->assertTrue(ValidStageList::contains('$match'));
        $this->assertTrue(ValidStageList::contains('$geoNear'));
        $this->assertTrue(ValidStageList::contains('$collStats'));
        $this->assertContains('$match', ValidStageList::STAGES);
    }

    /**
     * Test unknown operators are rejected as invalid.
     *
     * @return void
     */
    public function testInvalidStage(): void
    {
        $this->assertFalse(ValidStageList::contains('$nope'));
        $this->assertFalse(ValidStageList::contains('match'));
    }

    /**
     * Test restricted stages are reported as non-duplicable.
     *
     * @return void
     */
    public function testNonDuplicableStages(): void
    {
        $this->assertTrue(NonDuplicableStageList::contains('$out'));
        $this->assertTrue(NonDuplicableStageList::contains('$merge'));
        $this->assertTrue(NonDuplicableStageList::contains('$geoNear'));
        $this->assertContains('$out', NonDuplicableStageList::STAGES);
    }

    /**
     * Test repeatable stages are not restricted.
     *
     * @return void
     */
    public function testDuplicableStage(): void
    {
        $this->assertFalse(NonDuplicableStageList::contains('$match'));
        $this->assertFalse(NonDuplicableStageList::contains('$nope'));
    }

    /**
     * Test the catalogs cannot be instantiated.
     *
     * Covers the private constructors, which exist only to prevent
     * instantiation of the static catalogs.
     *
     * @return void
     */
    public function testCannotInstantiate(): void
    {
        foreach ([ValidStageList::class, NonDuplicableStageList::class] as $class) {
            $reflection = new ReflectionClass($class);
            $instance = $reflection->newInstanceWithoutConstructor();
            $reflection->getConstructor()?->invoke($instance);
            $this->assertInstanceOf($class, $instance);
        }
    }
}
