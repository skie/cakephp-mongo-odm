<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type;

use PHPStan\Testing\TypeInferenceTestCase;

class TypeNarrowingTest extends TypeInferenceTestCase
{
    /**
     * ODM calls narrow to collection, document, list and query types.
     *
     * @return void
     */
    public function testNarrowing(): void
    {
        foreach (self::gatherAssertTypes(__DIR__ . '/data/Narrowing.php') as $assert) {
            $this->assertFileAsserts(...$assert);
        }
    }

    /**
     * @inheritDoc
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-test.neon'];
    }
}
