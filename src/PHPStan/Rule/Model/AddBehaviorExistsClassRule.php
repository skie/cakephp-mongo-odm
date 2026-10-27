<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Rule\Model;

use Crustum\Mongo\ODM\BehaviorRegistry;
use Crustum\Mongo\PHPStan\Rule\LoadObjectExistsMongoClassRule;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;

class AddBehaviorExistsClassRule extends LoadObjectExistsMongoClassRule
{
    /**
     * @var string
     */
    protected string $identifier = 'mongo.addBehavior.existClass';

    /**
     * @var array<string>
     */
    protected array $collectionSourceMethods = ['addBehavior'];

    /**
     * @var array<string>
     */
    protected array $behaviorRegistryMethods = ['load'];

    private readonly MongoNameRegistry $mongoNameRegistry;

    /**
     * @param \Crustum\Mongo\PHPStan\Utility\MongoNameRegistry|null $mongoNameRegistry
     */
    public function __construct(?MongoNameRegistry $mongoNameRegistry = null)
    {
        $this->mongoNameRegistry = $mongoNameRegistry ?? MongoNameRegistry::instance();
    }

    /**
     * @inheritDoc
     */
    protected function getTargetClassName(string $name): ?string
    {
        return $this->mongoNameRegistry->getBehaviorClassName($name);
    }

    /**
     * @inheritDoc
     */
    protected function getDetails(string $reference, array $args): ?array
    {
        if (str_ends_with($reference, 'Collection')) {
            return [
                'alias' => $args[0] ?? null,
                'options' => $args[1] ?? null,
                'sourceMethods' => $this->collectionSourceMethods,
            ];
        }

        if ($reference === BehaviorRegistry::class) {
            return [
                'alias' => $args[0] ?? null,
                'options' => $args[1] ?? null,
                'sourceMethods' => $this->behaviorRegistryMethods,
            ];
        }

        return null;
    }
}
