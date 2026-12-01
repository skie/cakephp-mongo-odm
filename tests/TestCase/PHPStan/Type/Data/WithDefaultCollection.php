<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type\Data;

use TestApp\Model\Collection\ArticlesCollection;

/**
 * Fixture with a string collection default for the no-argument
 * `fetchCollection()` branch of the locator extension.
 *
 * Redeclares the trait property with a narrower type on purpose: the file is
 * analysed, never executed, and the string default is what the analysed
 * branch reads.
 */
class WithDefaultCollection extends ArticlesCollection
{
    /**
     * @var string
     */
    protected string $defaultCollection = 'Articles';
}
