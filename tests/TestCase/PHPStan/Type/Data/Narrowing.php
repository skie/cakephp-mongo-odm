<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type\Data;

use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\ODM\Query\SelectQuery;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\Document\Article;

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
        assertType(ArticlesCollection::class, $locator->get('Articles'));
        assertType(Article::class, $articles->get('000000000000000000000001'));
        assertType(Article::class, $articles->newEmptyDocument());
        assertType('array<int|string, string>', $articles->find('list')->toArray());
        assertType(
            'array<int|string, array<int|string, string>>',
            $articles->find('list', groupField: 'category_id')->toArray(),
        );
        assertType(SelectQuery::class, $articles->findByTitle('cake'));

        /** @var \Crustum\Mongo\ODM\Association\BelongsTo&\TestApp\Model\Collection\AuthorsCollection $assoc */
        $assoc = $articles->getAssociation('Authors');
        assertType(
            'Crustum\Mongo\ODM\Query\SelectQuery<TestApp\Model\Document\Author>',
            $assoc->find(),
        );
    }

    /**
     * @param bool $flag
     * @param \Crustum\Mongo\ODM\Locator\CollectionLocator $locator
     * @return void
     */
    public function unionAlias(bool $flag, CollectionLocator $locator): void
    {
        assertType(
            'TestApp\Model\Collection\ArticlesCollection|TestApp\Model\Collection\TagsCollection',
            $locator->get($flag ? 'Articles' : 'Tags'),
        );
    }
}
