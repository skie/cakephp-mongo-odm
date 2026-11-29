<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\AssociationCollection;
use Crustum\Mongo\PHPStan\Rule\Model\AddAssociationExistsCollectionClassRule;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake\FailingAssociationsCollection;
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
                'Call to ' . FailingAssociationsCollection::class . '::belongsTo could not find the class for "Missing"',
                19,
            ],
            [
                'Call to ' . FailingAssociationsCollection::class . '::hasMany could not find the class for "MissingMany"',
                21,
            ],
            [
                'Call to ' . FailingAssociationsCollection::class . '::embedOne could not find the class for "MissingEmbed"',
                23,
            ],
            [
                'Call to ' . FailingAssociationsCollection::class . '::embedMany could not find the class for "MissingTarget"',
                24,
            ],
            [
                'Call to ' . FailingAssociationsCollection::class . '::belongsTo could not find the class for "TestPluginTwo.Missing"',
                26,
            ],
            [
                'Call to ' . AssociationCollection::class . '::load could not find the class for "MissingAssoc"',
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
