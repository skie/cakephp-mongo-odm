<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use Cake\Datasource\FactoryLocator;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\CollectionRegistry;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the CollectionRegistry class.
 */
#[CoversClass(CollectionRegistry::class)]
class CollectionRegistryTest extends TestCase
{
    /**
     * Test the locator singleton can be replaced and restored.
     *
     * @return void
     */
    public function testSetAndGetCollectionLocator(): void
    {
        $original = CollectionRegistry::getCollectionLocator();
        $replacement = new CollectionLocator();

        try {
            CollectionRegistry::setCollectionLocator($replacement);
            $this->assertSame($replacement, CollectionRegistry::getCollectionLocator());
            $this->assertSame($replacement, FactoryLocator::get('Collection'));
        } finally {
            CollectionRegistry::setCollectionLocator($original);
        }

        $this->assertSame($original, CollectionRegistry::getCollectionLocator());
    }
}
