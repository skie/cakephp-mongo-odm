<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use ArrayObject;
use Cake\Event\Event;
use Cake\Validation\Validator;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\CollectionEventsTrait;
use Crustum\Mongo\ODM\Document;

class CollectionImplementedEventsTest extends TestCase
{
    /**
     * Check that defining methods inside table classes will result in event listeners
     */
    public function testImplementedEvents(): void
    {
        $collection = new ImplementedEventsCollection();
        $result = $collection->implementedEvents();
        $expected = [
            'Collection.beforeMarshal' => 'beforeMarshal',
            'Collection.buildValidator' => 'buildValidator',
            'Collection.beforeFind' => 'beforeFind',
            'Collection.beforeSave' => 'beforeSave',
            'Collection.afterSave' => 'afterSave',
            'Collection.beforeDelete' => 'beforeDelete',
            'Collection.afterDelete' => 'afterDelete',
            'Collection.afterRules' => 'afterRules',
        ];
        $this->assertEquals($expected, $result, 'Events do not match.');
    }

    public function testImplementedEventsWithCollectionEventsTrait(): void
    {
        $collection = new ImplementedAllEventsCollection();
        $result = $collection->implementedEvents();
        $expected = [
            'Collection.beforeMarshal' => 'beforeMarshal',
            'Collection.afterMarshal' => 'afterMarshal',
            'Collection.buildValidator' => 'buildValidator',
            'Collection.beforeFind' => 'beforeFind',
            'Collection.beforeSave' => 'beforeSave',
            'Collection.afterSave' => 'afterSave',
            'Collection.afterSaveCommit' => 'afterSaveCommit',
            'Collection.beforeDelete' => 'beforeDelete',
            'Collection.afterDelete' => 'afterDelete',
            'Collection.afterDeleteCommit' => 'afterDeleteCommit',
            'Collection.beforeRules' => 'beforeRules',
            'Collection.afterRules' => 'afterRules',
        ];
        $this->assertEquals($expected, $result, 'Events do not match.');
    }

    /**
     * Test that every trait hook is callable with its documented signature.
     *
     * The hooks are empty by design (same as Cake's `TableEventsTrait`); this
     * pins the signatures and keeps the trait covered.
     *
     * @return void
     */
    public function testTraitHooksAreCallable(): void
    {
        $collection = new ImplementedAllEventsCollection();
        $event = new Event('Collection.beforeSave', $collection);
        $document = new Document(['title' => 'Hello']);
        $query = $collection->find();
        $validator = new Validator();

        $this->assertNull($collection->beforeMarshal($event, new ArrayObject(), new ArrayObject()));
        $this->assertNull($collection->afterMarshal($event, $document, new ArrayObject(), new ArrayObject()));
        $this->assertNull($collection->buildValidator($event, $validator, 'default'));
        $this->assertNull($collection->beforeFind($event, $query, new ArrayObject(), true));
        $this->assertNull($collection->beforeSave($event, $document, new ArrayObject()));
        $this->assertNull($collection->afterSave($event, $document, new ArrayObject()));
        $this->assertNull($collection->afterSaveCommit($event, $document, new ArrayObject()));
        $this->assertNull($collection->beforeDelete($event, $document, new ArrayObject()));
        $this->assertNull($collection->afterDelete($event, $document, new ArrayObject()));
        $this->assertNull($collection->afterDeleteCommit($event, $document, new ArrayObject()));
        $this->assertNull($collection->beforeRules($event, $document, new ArrayObject(), 'create'));
        $this->assertNull($collection->afterRules($event, $document, new ArrayObject(), true, 'create'));
    }
}

// phpcs:disable
class ImplementedEventsCollection extends BaseCollection
{
    public function buildValidator(): void {}

    public function beforeMarshal(): void {}

    public function beforeFind(): void {}

    public function beforeSave(): void {}

    public function afterSave(): void {}

    public function beforeDelete(): void {}

    public function afterDelete(): void {}

    public function afterRules(): void {}
}

class ImplementedAllEventsCollection extends BaseCollection
{
    use CollectionEventsTrait;
}

// phpcs:enable
