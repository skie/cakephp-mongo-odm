<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Orm\Bridge;

use Cake\ORM\Table;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Query\SelectQuery;
use Crustum\Mongo\Orm\Bridge\Association;
use Crustum\Mongo\Orm\Bridge\HasOne;
use Crustum\Mongo\Orm\Bridge\MongoCollectionAwareInterface;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use TestApp\Model\Entity\Order;
use TestApp\Model\Table\BridgeOrdersTable;

/**
 * Tests the Direction-1 bridge Association base behavior through HasOne.
 */
#[CoversClass(Association::class)]
class AssociationTest extends TestCase
{
    /**
     * The Orders source table (bridge-aware fake).
     *
     * @var \Cake\ORM\Table&\Crustum\Mongo\Orm\Bridge\MongoCollectionAwareInterface
     */
    protected Table&MongoCollectionAwareInterface $Orders;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->Orders = $this->fetchTable(BridgeOrdersTable::class);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->Orders);

        parent::tearDown();
    }

    /**
     * Test accessors and fluent setters.
     *
     * @return void
     */
    public function testAccessorsAndFluentSetters(): void
    {
        $association = new HasOne('Profiles', $this->Orders, [
            'foreignKey' => 'order_id',
            'property' => 'profile',
        ]);

        $this->assertSame('Profiles', $association->getName());
        $this->assertSame($this->Orders, $association->getSource());
        $this->assertSame('order_id', $association->getForeignKey());
        $this->assertSame('profile', $association->getProperty());
        $this->assertSame([], $association->getConditions());
        $this->assertFalse($association->getDependent());
        $this->assertFalse($association->shouldAutoWrap());

        $this->assertSame($association, $association->setForeignKey(['order_id', 'x']));
        $this->assertSame(['order_id', 'x'], $association->getForeignKey());
        $this->assertSame($association, $association->setBindingKey('id'));
        $this->assertSame('id', $association->getBindingKey());
        $this->assertSame($association, $association->setProperty('mainProfile'));
        $this->assertSame('mainProfile', $association->getProperty());
        $this->assertSame($association, $association->setConditions(['active' => true]));
        $this->assertSame(['active' => true], $association->getConditions());
        $this->assertSame($association, $association->setDependent(true));
        $this->assertTrue($association->getDependent());
    }

    /**
     * Test getTarget() requires a Mongo-aware source table.
     *
     * @return void
     */
    public function testGetTargetRequiresMongoAwareSource(): void
    {
        $plain = new class (['alias' => 'Plain']) extends Table {
            /**
             * @return array<string>|string
             */
            public function getPrimaryKey(): array|string
            {
                return 'id';
            }
        };
        $association = new HasOne('Profiles', $plain);

        $this->expectException(InvalidArgumentException::class);
        $association->getTarget();
    }

    /**
     * Test getTarget() resolves the Mongo collection for aware sources.
     *
     * @return void
     */
    public function testGetTargetResolvesCollection(): void
    {
        $association = new HasOne('Profiles', $this->Orders);

        $this->assertInstanceOf(BaseCollection::class, $association->getTarget());
    }

    /**
     * Test find() returns a lazy query with conditions pre-applied.
     *
     * @return void
     */
    public function testFindAppliesConditions(): void
    {
        $association = new HasOne('Profiles', $this->Orders, [
            'conditions' => ['active' => true],
        ]);

        $query = $association->find();
        $this->assertInstanceOf(SelectQuery::class, $query);

        $plain = new HasOne('Profiles', $this->Orders);
        $this->assertInstanceOf(SelectQuery::class, $plain->find('all'));
    }

    /**
     * Test save() persists a document carrying the foreign key.
     *
     * @return void
     */
    public function testSaveWritesDocument(): void
    {
        $profiles = $this->getCollectionLocator()->get('BridgeProfiles');
        $profiles->deleteAll([]);

        $association = new HasOne('BridgeProfiles', $this->Orders, [
            'foreignKey' => 'order_id',
            'property' => 'profile',
        ]);

        $order = new Order(['id' => 7, 'customer_name' => 'fred']);
        $this->assertTrue($association->save($order, ['bio' => 'x']));

        $docs = $profiles->find()->where(['order_id' => 7])->toArray();
        $this->assertCount(1, $docs);
        $this->assertSame('x', $docs[0]->get('bio'));
    }

    /**
     * Test save() uses the first key of array key options.
     *
     * @return void
     */
    public function testSaveWithArrayKeys(): void
    {
        $profiles = $this->getCollectionLocator()->get('BridgeProfiles');
        $profiles->deleteAll([]);

        $association = new HasOne('BridgeProfiles', $this->Orders, [
            'foreignKey' => ['order_id', 'ignored'],
            'bindingKey' => ['id'],
            'property' => 'profile',
        ]);

        $order = new Order(['id' => 8, 'customer_name' => 'gina']);
        $this->assertTrue($association->save($order, 'scalar value'));

        $docs = $profiles->find()->where(['order_id' => 8])->toArray();
        $this->assertCount(1, $docs);
    }

    /**
     * Test injectRow() attaches values to entities and arrays.
     *
     * @return void
     */
    public function testInjectRow(): void
    {
        $association = new HasOne('Profiles', $this->Orders, [
            'foreignKey' => 'order_id',
            'property' => 'profile',
        ]);

        $order = new Order(['id' => 1]);
        $result = $association->injectRow($order, ['1' => ['bio' => 'x']]);
        $this->assertSame($order, $result);
        $this->assertSame(['bio' => 'x'], $order->get('profile'));

        $missing = new Order(['id' => 2]);
        $association->injectRow($missing, []);
        $this->assertNull($missing->get('profile'));

        $row = ['id' => 1];
        $returned = $association->injectRow($row, ['1' => ['bio' => 'x']]);
        $this->assertSame(['bio' => 'x'], $returned['profile']);

        $rowWithoutKey = ['name' => 'nobody'];
        $returned = $association->injectRow($rowWithoutKey, []);
        $this->assertNull($returned['profile']);

        $nested = $association->injectRow($order, ['1' => ['bio' => 'y']], 'custom');
        $this->assertSame(['bio' => 'y'], $nested->get('custom'));
    }

    /**
     * Test extractSourceKey() reads the binding key from rows.
     *
     * @return void
     */
    public function testGetSourceKeyField(): void
    {
        $association = new HasOne('Profiles', $this->Orders);

        $this->assertSame('id', $association->getSourceKeyField());
        $this->assertNull($association->getEmptyValue());
    }
}
