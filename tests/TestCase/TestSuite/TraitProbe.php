<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\TestSuite;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\Locator\LocatorAwareTrait;
use Crustum\Mongo\TestSuite\MongoTestTrait;

/**
 * Probe exposing the Mongo test trait under test.
 */
class TraitProbe extends TestCase
{
    use LocatorAwareTrait;
    use MongoTestTrait;

    /**
     * @param list<string> $fixtures
     * @return void
     */
    public function setFixtureNames(array $fixtures): void
    {
        $this->fixtures = $fixtures;
    }

    /**
     * @return \Cake\TestSuite\Fixture\FixtureStrategyInterface
     */
    public function exposeFixtureStrategy(): object
    {
        return $this->getFixtureStrategy();
    }

    /**
     * @return \Cake\TestSuite\Fixture\FixtureStrategyInterface
     */
    public function exposeMongoFixtureStrategy(): object
    {
        return $this->getMongoFixtureStrategy();
    }

    /**
     * @param string $fixtureName
     * @return class-string<\Crustum\Mongo\TestSuite\MongoFixtureInterface>|null
     */
    public function exposeResolveFixtureClass(string $fixtureName): ?string
    {
        return $this->resolveFixtureClass($fixtureName);
    }
}
