<?php
declare(strict_types=1);

namespace TestApp\Model\RefName;

use Crustum\Mongo\ODM\BaseCollection;

/**
 * Custom-named collection for TranslateBehavior reference-name tests.
 *
 * The basename does not end in `Collection`, so `referenceName()` keeps it
 * as-is instead of stripping a suffix.
 */
class PriceList extends BaseCollection
{
}
