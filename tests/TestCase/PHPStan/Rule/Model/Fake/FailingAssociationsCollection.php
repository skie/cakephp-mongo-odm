<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake;

use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\AssociationCollection;
use Crustum\Mongo\ODM\BaseCollection;

class FailingAssociationsCollection extends BaseCollection
{
    /**
     * @param array<string, mixed> $config
     * @return void
     */
    public function initialize(array $config): void
    {
        $this->belongsTo('Authors');
        $this->belongsTo('Missing');
        $this->hasMany('Tags');
        $this->hasMany('MissingMany');
        $this->embedOne('Addresses');
        $this->embedOne('MissingEmbed');
        $this->embedMany('Tags', ['className' => 'MissingTarget']);
        $this->belongsTo('TestPluginTwo.Comments');
        $this->belongsTo('TestPluginTwo.Missing');
    }

    /**
     * @param \Crustum\Mongo\ODM\AssociationCollection $registry
     * @param \Crustum\Mongo\ODM\BaseCollection $source
     * @return void
     */
    public function loadMissing(AssociationCollection $registry, BaseCollection $source): void
    {
        $registry->load(BelongsTo::class, 'Authors', $source);
        $registry->load(BelongsTo::class, 'MissingAssoc', $source);
    }
}
