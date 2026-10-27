<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Traits;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\PHPStan\Traits\DocumentClassFromCollectionClassTrait;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\Document\Article;

/**
 * Covers the `Collection` → `Document` convention mapping.
 */
class DocumentClassFromCollectionClassTraitTest extends TestCase
{
    /**
     * @var object
     */
    private object $subject;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new class {
            use DocumentClassFromCollectionClassTrait;

            /**
             * @param string $className
             */
            public function resolve(string $className): ?string
            {
                return $this->getDocumentClassByCollectionClass($className);
            }
        };
    }

    /**
     * `ArticlesCollection` maps to `Article`.
     *
     * @return void
     */
    public function testResolvesDocumentClass(): void
    {
        static::assertSame(Article::class, $this->subject->resolve(ArticlesCollection::class));
    }

    /**
     * Non-collection class names resolve to null.
     *
     * @return void
     */
    public function testReturnsNullForNonCollection(): void
    {
        static::assertNull($this->subject->resolve(Article::class));
        static::assertNull($this->subject->resolve('App\\Model\\Table\\ArticlesTable'));
    }
}
