<?php
declare(strict_types=1);

namespace TestApp\Model\RefName;

use Crustum\Mongo\ODM\BaseCollection;

/**
 * Degenerate collection class name for TranslateBehavior reference-name tests.
 *
 * The `Collection` basename carries no `*Collection` suffix to strip and is
 * not empty, so `referenceName()` falls back to the collection/alias name.
 */
class Collection extends BaseCollection
{
}
