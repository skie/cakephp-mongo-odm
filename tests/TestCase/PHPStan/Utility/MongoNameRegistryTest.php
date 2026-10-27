<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Utility;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\Document\Article;

/**
 * Covers short/plugin/FQCN name resolution for collections, documents and
 * behaviors.
 */
class MongoNameRegistryTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\PHPStan\Utility\MongoNameRegistry
     */
    private MongoNameRegistry $registry;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = MongoNameRegistry::instance('TestApp');
    }

    /**
     * Short collection names resolve to `Model\Collection\*Collection`.
     *
     * @return void
     */
    public function testGetCollectionClassName(): void
    {
        static::assertSame(
            ArticlesCollection::class,
            $this->registry->getCollectionClassName('Articles'),
        );
        static::assertNull($this->registry->getCollectionClassName('Missing'));
    }

    /**
     * Plugin-prefixed names resolve into the plugin namespace.
     *
     * @return void
     */
    public function testGetCollectionClassNamePlugin(): void
    {
        static::assertSame(
            'TestPluginTwo\\Model\\Collection\\CommentsCollection',
            $this->registry->getCollectionClassName('TestPluginTwo.Comments'),
        );
        static::assertSame(
            'Company\\TestPluginThree\\Model\\Collection\\TestPluginThreeCommentsCollection',
            $this->registry->getCollectionClassName('Company/TestPluginThree.TestPluginThreeComments'),
        );
        static::assertNull($this->registry->getCollectionClassName('TestPluginTwo.Missing'));
    }

    /**
     * Fully-qualified names pass through when the class exists.
     *
     * @return void
     */
    public function testGetClassNameFullyQualified(): void
    {
        static::assertSame(
            ArticlesCollection::class,
            $this->registry->getClassName(ArticlesCollection::class, '%s\\Model\\Collection\\%sCollection'),
        );
        static::assertNull(
            $this->registry->getClassName('Crustum\\Mongo\\Missing', '%s\\Model\\Collection\\%sCollection'),
        );
    }

    /**
     * Shipped behaviors resolve via the package fallback.
     *
     * @return void
     */
    public function testGetBehaviorClassName(): void
    {
        static::assertSame(
            'Crustum\\Mongo\\ODM\\Behavior\\TimestampBehavior',
            $this->registry->getBehaviorClassName('Timestamp'),
        );
        static::assertSame(
            'TestApp\\Model\\MongoBehavior\\TestBehavior',
            $this->registry->getBehaviorClassName('Test'),
        );
        static::assertNull($this->registry->getBehaviorClassName('Missing'));
    }

    /**
     * Document classes are derivable from the tested collection classes.
     *
     * @return void
     */
    public function testTestAppDocumentExists(): void
    {
        static::assertTrue(class_exists(Article::class));
    }
}
