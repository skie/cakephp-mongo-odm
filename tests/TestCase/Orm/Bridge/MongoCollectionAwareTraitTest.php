<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Orm\Bridge;

use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\Orm\Bridge\MongoCollectionAwareTrait;
use InvalidArgumentException;

/**
 * Tests the MongoCollectionAwareTrait.
 */
class MongoCollectionAwareTraitTest extends TestCase
{
    /**
     * Host exposing the trait.
     *
     * @var object
     */
    protected object $host;

    /**
     * The swapped-in locator, restored after each test.
     *
     * @var \Crustum\Mongo\ODM\Locator\CollectionLocator
     */
    protected CollectionLocator $locator;

    /**
     * @var mixed
     */
    protected mixed $originalLocator;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        static::setAppNamespace();

        $this->host = new class {
            use MongoCollectionAwareTrait;
        };

        $this->originalLocator = FactoryLocator::get('Collection');
        $this->locator = new CollectionLocator();
        FactoryLocator::add('Collection', $this->locator);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        FactoryLocator::add('Collection', $this->originalLocator);
        unset($this->host, $this->locator, $this->originalLocator);

        parent::tearDown();
    }

    /**
     * Test an alias resolving to a BaseCollection is returned.
     *
     * @return void
     */
    public function testGetMongoCollection(): void
    {
        $collection = $this->host->getMongoCollection('Test');

        $this->assertInstanceOf(BaseCollection::class, $collection);
    }

    /**
     * Test an alias resolving to another repository type throws.
     *
     * @return void
     */
    public function testGetMongoCollectionRejectsNonCollection(): void
    {
        $this->locator->set('NotACollection', new Table(['alias' => 'NotACollection']));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('`NotACollection` did not resolve to a BaseCollection.');

        $this->host->getMongoCollection('NotACollection');
    }
}
