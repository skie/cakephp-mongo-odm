<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type\Data;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Association\BelongsTo;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\ODM\Query\SelectQuery;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\Document\Article;
use function PHPStan\Testing\assertType;

class ExtensionBranches
{
    /**
     * Dynamic return type branches of the ODM PHPStan extensions.
     *
     * @param \Crustum\Mongo\ODM\Locator\CollectionLocator $locator
     * @param \TestApp\Model\Collection\ArticlesCollection $articles
     * @param Article $article
     * @param string $name
     * @param array<Article> $articleList
     * @param array<int, string> $stringList
     * @param Article|\TestApp\Model\Document\Author $either
     * @param array<int, Article>|array<string, Article> $eitherList
     * @param \Crustum\Mongo\ODM\Association\BelongsTo<\TestApp\Model\Collection\AuthorsCollection> $genericAssoc
     * @param \Crustum\Mongo\ODM\Association<\TestApp\Model\Collection\AuthorsCollection> $genericBaseAssoc
     * @param \Crustum\Mongo\ODM\Association<object> $plainObjectAssoc
     * @return void
     */
    public function run(
        CollectionLocator $locator,
        ArticlesCollection $articles,
        Article $article,
        string $name,
        array $articleList,
        array $stringList,
        object $either,
        array $eitherList,
        BelongsTo $genericAssoc,
        Association $genericBaseAssoc,
        Association $plainObjectAssoc,
    ): void {
        // CollectionLocatorDynamicReturnTypeExtension: non-literal and unknown names.
        assertType('Crustum\Mongo\ODM\BaseCollection', $locator->get($name));
        assertType('Crustum\Mongo\ODM\BaseCollection', $locator->get('MissingNope'));

        // Same extension via LocatorAwareTrait::fetchCollection().
        assertType(ArticlesCollection::class, $articles->fetchCollection('Articles'));
        assertType('Crustum\Mongo\ODM\BaseCollection', $articles->fetchCollection($name));

        // No-argument call: default collection is null, native type stands.
        assertType('Cake\Datasource\RepositoryInterface', $articles->fetchCollection());

        // No-argument call with a string default resolves through the registry.
        // WithDefaultCollection redeclares the trait property with a narrower
        // type on purpose: the file is analysed, never executed.
        $withDefault = new WithDefaultCollection();
        assertType(ArticlesCollection::class, $withDefault->fetchCollection());

        // CollectionFirstArgIsTheReturnTypeExtension: single, union and passthrough.
        assertType('TestApp\Model\Document\Article|false', $articles->save($article));
        assertType(
            'TestApp\Model\Document\Article|TestApp\Model\Document\Author|false',
            $articles->save($either),
        );
        assertType('TestApp\Model\Document\Article', $articles->saveOrFail($article));
        assertType(
            'array<TestApp\Model\Document\Article>|false',
            $articles->saveMany($articleList),
        );
        assertType(
            'array<int|string, TestApp\Model\Document\Article>|false',
            $articles->saveMany($eitherList),
        );
        assertType(
            'array<TestApp\Model\Document\Article>|false',
            $articles->deleteMany($articleList),
        );
        assertType('TestApp\Model\Document\Article', $articles->patchDocument($article, ['title' => 'x']));
        assertType(
            'array<int, TestApp\Model\Document\Article>',
            $articles->patchDocuments($articleList, ['title' => 'x']),
        );
        // Non-object values fall through to the entity extension.
        assertType('array<int, Cake\Datasource\EntityInterface>', $articles->patchDocuments($stringList, ['title' => 'x']));

        // Mixin extension on a generic association: target resolved from T.
        assertType(SelectQuery::class, $genericAssoc->findByName('x'));
        assertType(SelectQuery::class, $genericBaseAssoc->findByName('x'));
        assertType(SelectQuery::class, $plainObjectAssoc->findByName('x'));

        // Unknown names fall through every extension: undefined-method error type.
        // Asserting *ERROR* documents that typos stay loud instead of
        // silently resolving through __call().
        assertType('*ERROR*', $articles->findFoo());
        assertType('*ERROR*', $genericBaseAssoc->doSomething());

        // Property extension: instance properties resolve through the
        // collection reflection (access visibility is reported separately
        // and does not affect the inferred type here).
        assertType('string|null', $articles->alias);
        assertType('string|null', $genericBaseAssoc->alias);

        // Magic finder parameter parsing (and/or/fallback shapes).
        assertType(SelectQuery::class, $articles->findAllByTitle('x'));
        assertType(SelectQuery::class, $articles->findByTitleAndCategory('a', 'b'));
        assertType(SelectQuery::class, $articles->findByTitleOrCategory('a', 'b'));
        assertType(SelectQuery::class, $articles->findBy('x'));
    }
}
