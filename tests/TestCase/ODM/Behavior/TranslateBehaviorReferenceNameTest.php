<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Behavior;

use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\ODM\Behavior\TranslateBehavior;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Collection\ArticlesCollection;
use TestApp\Model\RefName\Collection as BareCollection;
use TestApp\Model\RefName\PriceList;

/**
 * Tests how `TranslateBehavior` derives its reference name.
 *
 * The behavior is constructed directly (no `addBehavior()`), so no
 * translation strategy — and no database — is involved: the reference name
 * is resolved in the constructor.
 */
#[CoversClass(TranslateBehavior::class)]
class TranslateBehaviorReferenceNameTest extends TestCase
{
    /**
     * Tests that a `*Collection` class name is stripped to the reference name.
     *
     * @return void
     */
    public function testReferenceNameStripsCollectionSuffix(): void
    {
        $collection = new ArticlesCollection([
            'alias' => 'TranslateArticles',
            'collection' => 'articles',
            'connection' => ConnectionManager::get('test_mongo'),
        ]);

        $behavior = new TranslateBehavior($collection, []);

        $this->assertSame('Articles', $behavior->getConfig('referenceName'));
    }

    /**
     * Tests that a custom class name is kept as the reference name.
     *
     * @return void
     */
    public function testReferenceNameKeepsCustomClassName(): void
    {
        $collection = new PriceList([
            'alias' => 'PriceList',
            'collection' => 'price_list',
            'connection' => ConnectionManager::get('test_mongo'),
        ]);

        $behavior = new TranslateBehavior($collection, []);

        $this->assertSame('PriceList', $behavior->getConfig('referenceName'));
    }

    /**
     * Tests that a bare `Collection` basename falls back to the collection name.
     *
     * @return void
     */
    public function testReferenceNameFallsBackForBareCollectionName(): void
    {
        $collection = new BareCollection([
            'alias' => 'mycustom',
            'collection' => 'mycustom_probe',
            'connection' => ConnectionManager::get('test_mongo'),
        ]);

        $behavior = new TranslateBehavior($collection, []);

        $this->assertSame('MycustomProbe', $behavior->getConfig('referenceName'));
    }
}
