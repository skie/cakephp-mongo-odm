<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model;

use CakeDC\PHPStan\Testing\AnalyseCheckLineStartsWithTrait;
use Crustum\Mongo\PHPStan\Rule\Model\AddAssociationMatchOptionsTypesRule;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleLevelHelper;
use PHPStan\Testing\RuleTestCase;

class AddAssociationMatchOptionsTypesRuleTest extends RuleTestCase
{
    use AnalyseCheckLineStartsWithTrait;

    /**
     * @return \PHPStan\Rules\Rule
     */
    protected function getRule(): Rule
    {
        return new AddAssociationMatchOptionsTypesRule(
            static::getContainer()->getByType(RuleLevelHelper::class),
        );
    }

    /**
     * @return void
     */
    public function testRule(): void
    {
        $this->analyseCheckLineStartsWith([__DIR__ . '/Fake/FailingOptionsCollection.php'], [
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingOptionsCollection::belongsTo with option "foreignKey"',
                16,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingOptionsCollection::belongsTo with unknown option "nope".',
                17,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingOptionsCollection::embedOne with option "notSaved"',
                18,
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
