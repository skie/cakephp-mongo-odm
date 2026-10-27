<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\BehaviorRegistry;
use Crustum\Mongo\PHPStan\Rule\Model\AddBehaviorExistsClassRule;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingBehaviorsCollection;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

class AddBehaviorExistsClassRuleTest extends RuleTestCase
{
    /**
     * @return \PHPStan\Rules\Rule
     */
    protected function getRule(): Rule
    {
        return new AddBehaviorExistsClassRule(new MongoNameRegistry('TestApp'));
    }

    /**
     * @return void
     */
    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/Fake/FailingBehaviorsCollection.php'], [
            [
                'Call to ' . FailingBehaviorsCollection::class . '::addBehavior could not find the class for "Missing"',
                18,
            ],
            [
                'Call to ' . BehaviorRegistry::class . '::load could not find the class for "MissingRegistry"',
                28,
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
