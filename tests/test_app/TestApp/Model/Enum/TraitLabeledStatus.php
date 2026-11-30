<?php
declare(strict_types=1);

namespace TestApp\Model\Enum;

use Crustum\Mongo\ODM\Enum\EnumLabelTrait;

/**
 * Fixture backed enum using the ODM label trait.
 */
enum TraitLabeledStatus: string
{
    use EnumLabelTrait;

    case Active = 'active';
    case InProgress = 'in_progress';
    case OnHold = 'on_hold';
}
