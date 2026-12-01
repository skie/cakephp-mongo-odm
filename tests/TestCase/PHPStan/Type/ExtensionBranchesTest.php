<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type;

use PHPStan\Testing\TypeInferenceTestCase;

class ExtensionBranchesTest extends TypeInferenceTestCase
{
    /**
     * Dynamic return type branches of the ODM PHPStan extensions.
     *
     * @return void
     */
    public function testExtensionBranches(): void
    {
        foreach (self::gatherAssertTypes(__DIR__ . '/Data/ExtensionBranches.php') as $assert) {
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
