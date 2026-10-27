<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake;

use Crustum\Mongo\ODM\BaseCollection;

class FailingOptionsCollection extends BaseCollection
{
    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        $this->belongsTo('Authors', ['foreignKey' => 123]);
        $this->belongsTo('Authors', ['nope' => true]);
        $this->embedOne('Addresses', ['notSaved' => 'yes']);
        $this->hasMany('Tags', ['saveStrategy' => 'append']);
        $this->belongsToMany('Tags', ['target' => 'Tags']);
    }
}
