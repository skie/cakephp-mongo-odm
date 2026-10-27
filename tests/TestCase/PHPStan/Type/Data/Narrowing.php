<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type\Data;

use Crustum\Mongo\ODM\Locator\CollectionLocator;
use TestApp\Model\Collection\ArticlesCollection;
use function PHPStan\Testing\assertType;

class Narrowing
{
    /**
     * @param \Crustum\Mongo\ODM\Locator\CollectionLocator $locator
     * @param \TestApp\Model\Collection\ArticlesCollection $articles
     * @return void
     */
    public function run(CollectionLocator $locator, ArticlesCollection $articles): void
    {
        assertType('TestApp\Model\Collection\ArticlesCollection', $locator->get('Articles'));
        assertType('TestApp\Model\Document\Article', $articles->get('000000000000000000000001'));
        assertType('TestApp\Model\Document\Article', $articles->newEmptyDocument());
        assertType('array<int|string, string>', $articles->find('list')->toArray());
        assertType(
            'array<int|string, array<int|string, string>>',
            $articles->find('list', groupField: 'category_id')->toArray(),
        );
        assertType('Crustum\Mongo\ODM\Query\SelectQuery', $articles->findByTitle('cake'));

        /** @var \Crustum\Mongo\ODM\Association\BelongsTo&\TestApp\Model\Collection\AuthorsCollection $assoc */
        $assoc = $articles->getAssociation('Authors');
        assertType(
            'Crustum\Mongo\ODM\Query\SelectQuery<TestApp\Model\Document\Author>',
            $assoc->find(),
        );
    }
}
