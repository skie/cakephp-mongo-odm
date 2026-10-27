<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Utility;

use Cake\TestSuite\TestCase;
use Company\TestPluginThree\Model\Collection\TestPluginThreeCommentsCollection;
use Crustum\Mongo\ODM\Behavior\TimestampBehavior;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use PHPStan\Reflection\ReflectionProvider;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\Document\Article;
use TestApp\Model\MongoBehavior\TestBehavior;
use TestPluginTwo\Model\Collection\CommentsCollection;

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
        self::assertSame(
            ArticlesCollection::class,
            $this->registry->getCollectionClassName('Articles'),
        );
        self::assertNull($this->registry->getCollectionClassName('Missing'));
    }

    /**
     * Plugin-prefixed names resolve into the plugin namespace.
     *
     * @return void
     */
    public function testGetCollectionClassNamePlugin(): void
    {
        self::assertSame(
            CommentsCollection::class,
            $this->registry->getCollectionClassName('TestPluginTwo.Comments'),
        );
        self::assertSame(
            TestPluginThreeCommentsCollection::class,
            $this->registry->getCollectionClassName('Company/TestPluginThree.TestPluginThreeComments'),
        );
        self::assertNull($this->registry->getCollectionClassName('TestPluginTwo.Missing'));
    }

    /**
     * Fully-qualified names pass through when the class exists.
     *
     * @return void
     */
    public function testGetClassNameFullyQualified(): void
    {
        self::assertSame(
            ArticlesCollection::class,
            $this->registry->getClassName(ArticlesCollection::class, '%s\\Model\\Collection\\%sCollection'),
        );
        self::assertNull(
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
        self::assertSame(
            TimestampBehavior::class,
            $this->registry->getBehaviorClassName('Timestamp'),
        );
        self::assertSame(
            TestBehavior::class,
            $this->registry->getBehaviorClassName('Test'),
        );
        self::assertNull($this->registry->getBehaviorClassName('Missing'));
    }

    /**
     * A provided ReflectionProvider replaces runtime `class_exists()`.
     *
     * @return void
     */
    public function testReflectionProviderReplacesClassExists(): void
    {
        $provider = $this->createStub(ReflectionProvider::class);
        $provider->method('hasClass')->willReturn(true);
        $registry = new MongoNameRegistry('TestApp', $provider);
        self::assertSame(
            'TestApp\\Model\\Collection\\GhostCollection',
            $registry->getCollectionClassName('Ghost'),
        );
    }

    /**
     * Document classes are derivable from the tested collection classes.
     *
     * @return void
     */
    public function testTestAppDocumentExists(): void
    {
        self::assertTrue(class_exists(Article::class));
    }
}
