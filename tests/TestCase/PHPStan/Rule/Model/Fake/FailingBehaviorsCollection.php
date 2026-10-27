<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\BehaviorRegistry;

class FailingBehaviorsCollection extends BaseCollection
{
    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        $this->addBehavior('Timestamp');
        $this->addBehavior('Missing');
    }

    /**
     * @param \Crustum\Mongo\ODM\BehaviorRegistry $registry
     * @return void
     */
    public function loadMissing(BehaviorRegistry $registry): void
    {
        $registry->load('Timestamp');
        $registry->load('MissingRegistry');
    }
}
