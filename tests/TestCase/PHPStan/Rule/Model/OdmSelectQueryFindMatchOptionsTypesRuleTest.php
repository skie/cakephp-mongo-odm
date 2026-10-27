<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model;

use CakeDC\PHPStan\Testing\AnalyseCheckLineStartsWithTrait;
use Crustum\Mongo\PHPStan\Rule\Model\OdmSelectQueryFindMatchOptionsTypesRule;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleLevelHelper;
use PHPStan\Testing\RuleTestCase;
use TestApp\Model\Collection\ArticlesCollection;

class OdmSelectQueryFindMatchOptionsTypesRuleTest extends RuleTestCase
{
    use AnalyseCheckLineStartsWithTrait;

    /**
     * @return \PHPStan\Rules\Rule
     */
    protected function getRule(): Rule
    {
        return new OdmSelectQueryFindMatchOptionsTypesRule(
            static::getContainer()->getByType(RuleLevelHelper::class),
        );
    }

    /**
     * @return void
     */
    public function testRule(): void
    {
        $this->analyseCheckLineStartsWith([__DIR__ . '/Fake/FailingCollectionFind.php'], [
            [
                'Call to ' . ArticlesCollection::class . '::find with option "limit"',
                17,
            ],
        ]);
    }

    /**
     * @inheritDoc
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../../phpstan-test.neon'];
    }
}
