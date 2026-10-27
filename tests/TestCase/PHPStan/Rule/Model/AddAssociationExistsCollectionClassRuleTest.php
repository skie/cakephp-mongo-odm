<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model;

use Crustum\Mongo\PHPStan\Rule\Model\AddAssociationExistsCollectionClassRule;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

class AddAssociationExistsCollectionClassRuleTest extends RuleTestCase
{
    /**
     * @return \PHPStan\Rules\Rule
     */
    protected function getRule(): Rule
    {
        return new AddAssociationExistsCollectionClassRule(new MongoNameRegistry('TestApp'));
    }

    /**
     * @return void
     */
    public function testRule(): void
    {
        $this->analyse([__DIR__ . '/Fake/FailingAssociationsCollection.php'], [
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection::belongsTo could not find the class for "Missing"',
                19,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection::hasMany could not find the class for "MissingMany"',
                21,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection::embedOne could not find the class for "MissingEmbed"',
                23,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection::embedMany could not find the class for "MissingTarget"',
                24,
            ],
            [
                'Call to Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection::belongsTo could not find the class for "TestPluginTwo.Missing"',
                26,
            ],
            [
                'Call to Crustum\Mongo\ODM\AssociationCollection::load could not find the class for "MissingAssoc"',
                37,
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
