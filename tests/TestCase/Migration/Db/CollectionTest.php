<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db;

use BadMethodCallException;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\SchemaManager;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Adapter\CakeMongoAdapter;
use Crustum\Mongo\Migration\Db\Adapter\RecordingAdapter;
use Crustum\Mongo\Migration\Db\Collection;
use Crustum\Mongo\Migration\Db\FieldDefinition;
use Crustum\Mongo\Migration\Db\IndexDefinition;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use MongoDB\Collection as MongoCollection;
use MongoDB\DeleteResult;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the fluent Db\Collection migration builder.
 *
 * Unit sections use an in-memory fake adapter; create/update/drop run against
 * the real Mongo connection.
 */
#[CoversClass(Collection::class)]
#[CoversClass(AddField::class)]
#[CoversClass(ChangeField::class)]
#[CoversClass(RemoveField::class)]
#[CoversClass(FieldDefinition::class)]
#[CoversClass(IndexDefinition::class)]
class CollectionTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * @var \Crustum\Mongo\Database\Schema\SchemaManager
     */
    protected SchemaManager $manager;

    /**
     * @var \Crustum\Mongo\Migration\Db\Adapter\CakeMongoAdapter
     */
    protected CakeMongoAdapter $adapter;

    /**
     * Collections created during the test run.
     *
     * @var list<string>
     */
    protected array $created = [];

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
        $this->manager = new SchemaManager($this->connection);
        $this->adapter = new CakeMongoAdapter($this->connection);
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->created as $name) {
            if (in_array($name, $this->manager->listCollections(), true)) {
                $this->manager->dropCollection($name);
            }
        }

        parent::tearDown();
    }

    /**
     * Test getAdapter throws when no adapter was provided.
     *
     * @return void
     */
    public function testGetAdapterThrows(): void
    {
        $collection = new Collection('mig_articles');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('There is no database adapter set yet, cannot proceed');

        $collection->getAdapter();
    }

    /**
     * Test hasPendingActions reflects declared actions.
     *
     * @return void
     */
    public function testHasPendingActions(): void
    {
        $collection = new Collection('mig_articles', [], new FakeAdapter());

        $this->assertFalse($collection->hasPendingActions());

        $collection->addField('name', 'string');
        $this->assertTrue($collection->hasPendingActions());

        $collection->reset();
        $this->assertFalse($collection->hasPendingActions());

        $collection->addIndex(['email']);
        $this->assertTrue($collection->hasPendingActions());

        $collection->reset();
        $collection->setValidator(['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]]);
        $this->assertTrue($collection->hasPendingActions());

        $collection->reset();
        $collection->drop();
        $this->assertTrue($collection->hasPendingActions());
    }

    /**
     * Test field bookkeeping.
     *
     * @return void
     */
    public function testFieldBookkeeping(): void
    {
        $collection = new Collection('mig_articles', [], new FakeAdapter());

        $collection->addField('name', 'string');
        $collection->addColumn('author_id', 'objectid');
        $this->assertTrue($collection->hasField('name'));
        $this->assertTrue($collection->hasField('author_id'));
        $this->assertFalse($collection->hasField('nope'));

        $collection->removeField('name');
        $this->assertFalse($collection->hasField('name'));
    }

    /**
     * Test create() with fields emits a createCollection carrying a validator
     * built from the fields, plus index creation.
     *
     * @return void
     */
    public function testCreateWithFieldsAgainstFakeAdapter(): void
    {
        $fake = new FakeAdapter();
        $collection = new Collection('mig_articles', [], $fake);
        $collection->addField('name', 'string');
        $collection->addField('author_id', 'objectid');
        $collection->addIndex(['author_id']);

        $collection->create();

        $this->assertArrayHasKey('mig_articles', $fake->collections);
        $validator = $fake->collections['mig_articles']['validator'];
        $this->assertSame('object', $validator['$jsonSchema']['bsonType']);
        $this->assertSame('string', $validator['$jsonSchema']['properties']['name']['bsonType']);
        $this->assertSame('objectId', $validator['$jsonSchema']['properties']['author_id']['bsonType']);
        $this->assertArrayHasKey('author_id_1', $fake->collections['mig_articles']['indexes']);
    }

    /**
     * Test create() with an explicit validator option.
     *
     * @return void
     */
    public function testCreateWithExplicitValidatorAgainstFakeAdapter(): void
    {
        $fake = new FakeAdapter();
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => ['x' => ['bsonType' => 'int']]]];
        $collection = new Collection('mig_articles', ['validator' => $validator], $fake);

        $collection->create();

        $this->assertSame($validator, $fake->collections['mig_articles']['validator']);
    }

    /**
     * Test create() with an embedded (nested) field declared via options.
     *
     * `items` (array of objects → embedMany) and `properties` (object →
     * embedOne) are carried into the validator verbatim so migrations can
     * declare embedded documents without hand-writing setValidator().
     *
     * @return void
     */
    public function testCreateWithEmbeddedFieldAgainstFakeAdapter(): void
    {
        $fake = new FakeAdapter();
        $collection = new Collection('mig_users', [], $fake);
        $collection->addField('username', 'string');
        $collection->addField('addresses', 'collection', [
            'items' => [
                'bsonType' => 'object',
                'properties' => [
                    'street' => ['bsonType' => 'string'],
                    'city' => ['bsonType' => 'string'],
                ],
            ],
        ]);

        $collection->create();

        $this->assertArrayHasKey('mig_users', $fake->collections);
        $properties = $fake->collections['mig_users']['validator']['$jsonSchema']['properties'];
        $this->assertSame('array', $properties['addresses']['bsonType']);
        $this->assertSame('object', $properties['addresses']['items']['bsonType']);
        $this->assertSame('string', $properties['addresses']['items']['properties']['street']['bsonType']);
    }

    /**
     * Test drop() against the fake adapter drops the collection.
     *
     * @return void
     */
    public function testDropAgainstFakeAdapter(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');

        $collection = new Collection('mig_articles', [], $fake);
        $collection->drop();
        $collection->create();

        $this->assertArrayNotHasKey('mig_articles', $fake->collections);
    }

    /**
     * Test create() round-trip against a real database.
     *
     * @return void
     */
    public function testCreateRoundTrip(): void
    {
        $name = 'mig_col_create';
        $this->created[] = $name;

        $collection = new Collection($name, [], $this->adapter);
        $collection->addField('name', 'string');
        $collection->addField('author_id', 'objectid');
        $collection->addIndex(['author_id']);
        $collection->create();

        $this->assertTrue($this->adapter->hasCollection($name));

        $validator = $this->manager->getValidator($name);
        $this->assertSame(
            'objectId',
            $validator['$jsonSchema']['properties']['author_id']['bsonType'],
        );

        $indexes = $this->manager->listIndexes($name);
        $this->assertArrayHasKey('author_id_1', $indexes);
    }

    /**
     * Test update() merges new fields into the existing validator.
     *
     * @return void
     */
    public function testUpdateMergesFields(): void
    {
        $name = 'mig_col_update';
        $this->created[] = $name;

        $collection = new Collection($name, [], $this->adapter);
        $collection->addField('name', 'string');
        $collection->create();

        $update = new Collection($name, [], $this->adapter);
        $update->addField('email', 'string');
        $update->update();

        $validator = $this->manager->getValidator($name);
        $properties = $validator['$jsonSchema']['properties'];
        $this->assertArrayHasKey('name', $properties);
        $this->assertArrayHasKey('email', $properties);
    }

    /**
     * Test drop() against a real database removes the collection.
     *
     * @return void
     */
    public function testDropRoundTrip(): void
    {
        $name = 'mig_col_drop';
        $this->created[] = $name;

        $collection = new Collection($name, [], $this->adapter);
        $collection->addField('name', 'string');
        $collection->create();
        $this->assertTrue($this->adapter->hasCollection($name));

        $drop = new Collection($name, [], $this->adapter);
        $drop->drop();
        $drop->create();

        $this->assertFalse($this->adapter->hasCollection($name));
    }

    /**
     * Test a create() recorded through the RecordingAdapter reverses to a drop.
     *
     * The plan records a `createCollection` command by intent (not by live
     * existence), so re-running the same create() in the down direction and
     * executing the inverted commands drops the collection — even though it
     * already exists.
     *
     * @return void
     */
    public function testCreateIsReversedThroughRecordingAdapter(): void
    {
        $name = 'mig_col_reverse';
        $this->created[] = $name;

        $collection = new Collection($name, [], $this->adapter);
        $collection->addField('name', 'string');
        $collection->create();
        $this->assertTrue($this->adapter->hasCollection($name));

        $recording = new RecordingAdapter($this->adapter);
        $replay = new Collection($name, [], $recording);
        $replay->addField('name', 'string');
        $replay->create();

        $recording->executeInvertedCommands();

        $this->assertFalse($this->adapter->hasCollection($name));
    }

    /**
     * Test a field removal on update is applied to the validator.
     *
     * @return void
     */
    public function testUpdateRemovesField(): void
    {
        $name = 'mig_col_remove_field';
        $this->created[] = $name;

        $collection = new Collection($name, [], $this->adapter);
        $collection->addField('name', 'string');
        $collection->addField('email', 'string');
        $collection->create();

        $update = new Collection($name, [], $this->adapter);
        $update->removeField('email');
        $update->update();

        $validator = $this->manager->getValidator($name);
        $properties = $validator['$jsonSchema']['properties'];
        $this->assertArrayHasKey('name', $properties);
        $this->assertArrayNotHasKey('email', $properties);
    }

    /**
     * Test changeField updates the validator property type on update.
     *
     * @return void
     */
    public function testChangeField(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        $fake->setValidator('mig_articles', [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => ['age' => ['bsonType' => 'string']],
                'additionalProperties' => true,
            ],
        ]);

        $collection = new Collection('mig_articles', [], $fake);
        $collection->changeField('age', 'integer');
        $this->assertTrue($collection->hasPendingActions());
        $collection->update();

        $properties = $fake->collections['mig_articles']['validator']['$jsonSchema']['properties'];
        $this->assertSame('int', $properties['age']['bsonType']);

        $definition = $collection->getField('age');
        $this->assertNull($definition);
    }

    /**
     * Test renameField moves the validator property and data on update.
     *
     * @return void
     */
    public function testRenameField(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        $fake->setValidator('mig_articles', [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => ['name' => ['bsonType' => 'string']],
                'additionalProperties' => true,
            ],
        ]);

        $collection = new Collection('mig_articles', [], $fake);
        $collection->renameField('name', 'full_name');
        $collection->update();

        $properties = $fake->collections['mig_articles']['validator']['$jsonSchema']['properties'];
        $this->assertArrayNotHasKey('name', $properties);
        $this->assertSame('string', $properties['full_name']['bsonType']);

        $methods = array_column($fake->calls, 0);
        $this->assertContains('renameField', $methods);
    }

    /**
     * Test renameField rejects empty or identical names.
     *
     * @return void
     */
    public function testRenameFieldRejectsBadNames(): void
    {
        $collection = new Collection('mig_articles', [], new FakeAdapter());

        $this->expectException(RuntimeException::class);
        $collection->renameField('name', 'name');
    }

    /**
     * Test rename() renames the collection on update.
     *
     * @return void
     */
    public function testRenameCollection(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_old');

        $collection = new Collection('mig_old', [], $fake);
        $collection->rename('mig_new');
        $this->assertTrue($collection->hasPendingActions());
        $collection->update();

        $this->assertArrayNotHasKey('mig_old', $fake->collections);
        $this->assertArrayHasKey('mig_new', $fake->collections);
    }

    /**
     * Test rename() on create() throws: renames only apply to updates.
     *
     * @return void
     */
    public function testRenameOnCreateThrows(): void
    {
        $collection = new Collection('mig_old', [], new FakeAdapter());
        $collection->rename('mig_new');

        $this->expectException(RuntimeException::class);
        $collection->create();
    }

    /**
     * Test update() on a missing collection throws instead of writing into the void.
     *
     * @return void
     */
    public function testUpdateOnMissingThrows(): void
    {
        $collection = new Collection('mig_missing', [], new FakeAdapter());
        $collection->addField('name', 'string');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Did you mean create()?');
        $collection->update();
    }

    /**
     * Test save() creates when missing and updates when present.
     *
     * @return void
     */
    public function testSave(): void
    {
        $fake = new FakeAdapter();

        $collection = new Collection('mig_save', [], $fake);
        $collection->addField('name', 'string');
        $collection->save();
        $this->assertArrayHasKey('mig_save', $fake->collections);

        $update = new Collection('mig_save', [], $fake);
        $update->addField('email', 'string');
        $update->save();

        $properties = $fake->collections['mig_save']['validator']['$jsonSchema']['properties'];
        $this->assertArrayHasKey('name', $properties);
        $this->assertArrayHasKey('email', $properties);
    }

    /**
     * Test truncate() deletes documents while keeping the collection.
     *
     * @return void
     */
    public function testTruncate(): void
    {
        $result = $this->createStub(DeleteResult::class);
        $result->method('getDeletedCount')->willReturn(3);
        $mongo = $this->createStub(MongoCollection::class);
        $mongo->method('deleteMany')->willReturn($result);

        $fake = new class ($mongo) extends FakeAdapter {
            public function __construct(private MongoCollection $mongo)
            {
            }

            public function getCollection(string $name): MongoCollection
            {
                return $this->mongo;
            }
        };

        $collection = new Collection('mig_articles', [], $fake);
        $this->assertSame(3, $collection->truncate());
    }

    /**
     * Test field/index/validator accessors on the builder.
     *
     * @return void
     */
    public function testAccessors(): void
    {
        $collection = new Collection('mig_articles', [], new FakeAdapter());
        $collection->addField('name', 'string');
        $collection->changeField('age', 'integer');
        $collection->addIndex(['email'], ['unique' => true]);
        $collection->setValidator(['$jsonSchema' => ['bsonType' => 'object']]);

        $this->assertTrue($collection->hasField('name'));
        $this->assertTrue($collection->hasField('age'));
        $this->assertFalse($collection->hasField('nope'));
        $this->assertSame('string', $collection->getField('name')?->type);
        $this->assertSame('integer', $collection->getField('age')?->type);
        $this->assertNull($collection->getField('nope'));
        $this->assertCount(2, $collection->getFields());
        $this->assertSame([], $collection->getOptions());
        $this->assertTrue($collection->hasIndex('email_1'));
        $this->assertFalse($collection->hasIndex('nope'));
        $this->assertTrue($collection->hasValidator());
        $this->assertSame(
            ['$jsonSchema' => ['bsonType' => 'object']],
            $collection->getValidator(),
        );
    }

    /**
     * Test removing an index drops it on update.
     *
     * @return void
     */
    public function testRemoveIndex(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        $fake->createIndex('mig_articles', ['email' => 1]);
        $fake->calls = [];

        $collection = new Collection('mig_articles', [], $fake);
        $collection->addIndex(['age' => 1]);
        $collection->removeIndex('email_1');
        $collection->update();

        $this->assertArrayHasKey('age_1', $fake->collections['mig_articles']['indexes']);
        $this->assertArrayNotHasKey('email_1', $fake->collections['mig_articles']['indexes']);
    }

    /**
     * Test changing then removing a field keeps the removal with its definition.
     *
     * @return void
     */
    public function testChangeThenRemoveField(): void
    {
        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        $fake->setValidator('mig_articles', [
            '$jsonSchema' => ['bsonType' => 'object', 'properties' => ['age' => ['bsonType' => 'string']]],
        ]);

        $collection = new Collection('mig_articles', [], $fake);
        $collection->changeField('age', 'integer');
        $collection->removeField('age');
        $collection->update();

        $this->assertArrayNotHasKey(
            'age',
            $fake->collections['mig_articles']['validator']['$jsonSchema']['properties'],
        );
    }

    /**
     * Test SQL-only stubs fail loudly instead of fatalling.
     *
     * @return void
     */
    public function testUnsupportedStubsThrow(): void
    {
        $collection = new Collection('mig_articles', [], new FakeAdapter());

        foreach (
            [
            'addForeignKey',
            'dropForeignKey',
            'addCheckConstraint',
            'dropCheckConstraint',
            'createTrigger',
            'dropTrigger',
            'partitionBy',
            ] as $method
        ) {
            try {
                $collection->{$method}();
                $this->fail(sprintf('Expected %s() to throw.', $method));
            } catch (BadMethodCallException $e) {
                $this->assertStringContainsString('not supported on Mongo', $e->getMessage());
            }
        }
    }
}
