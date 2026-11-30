<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Schema;

use ArrayIterator;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Schema\Index;
use Crustum\Mongo\Database\Schema\SchemaManager;
use Crustum\Mongo\Database\Schema\Validator;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Driver\CursorInterface;
use MongoDB\Model\CollectionInfo;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for SchemaManager against a real Mongo connection.
 */
#[CoversClass(SchemaManager::class)]
class SchemaManagerTest extends TestCase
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
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
        $this->manager = new SchemaManager($this->connection);
    }

    /**
     * Test createCollection and dropCollection round-trip.
     *
     * @return void
     */
    public function testCreateAndDropCollection(): void
    {
        $name = 'sm_create_test';
        $this->connection->getDatabase()->dropCollection($name);

        $this->assertTrue($this->manager->createCollection($name));
        $this->assertContains($name, $this->manager->listCollections());

        $this->assertTrue($this->manager->dropCollection($name));
        $this->assertNotContains($name, $this->manager->listCollections());
    }

    /**
     * Test createCollection with a validator option.
     *
     * @return void
     */
    public function testCreateCollectionWithValidator(): void
    {
        $name = 'sm_validator_test';
        $this->connection->getDatabase()->dropCollection($name);

        $this->manager->createCollection($name, [
            'validator' => [
                '$jsonSchema' => [
                    'bsonType' => 'object',
                    'required' => ['title'],
                    'properties' => ['title' => ['bsonType' => 'string']],
                ],
            ],
        ]);

        $validator = $this->manager->getValidator($name);
        $this->assertIsArray($validator);
        $this->assertArrayHasKey('$jsonSchema', $validator);

        $this->connection->getDatabase()->dropCollection($name);
    }

    /**
     * Test setValidator updates collection validation.
     *
     * @return void
     */
    public function testSetValidator(): void
    {
        $name = 'sm_set_validator_test';
        $this->connection->getDatabase()->dropCollection($name);
        $this->manager->createCollection($name);

        $this->manager->setValidator($name, [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => ['status' => ['bsonType' => 'string']],
            ],
        ]);

        $validator = $this->manager->getValidator($name);
        $this->assertArrayHasKey('$jsonSchema', $validator);

        $this->manager->setValidator($name, null);
        $this->assertNull($this->manager->getValidator($name));

        $this->connection->getDatabase()->dropCollection($name);
    }

    /**
     * Test createIndex and listIndexes.
     *
     * @return void
     */
    public function testCreateIndex(): void
    {
        $name = 'sm_index_test';
        $this->connection->getDatabase()->dropCollection($name);
        $this->manager->createCollection($name);

        $indexName = $this->manager->createIndex($name, ['title' => 1]);
        $indexes = $this->manager->listIndexes($name);

        $this->assertArrayHasKey($indexName, $indexes);
        $this->assertSame(['title' => 1], $indexes[$indexName]['key']);

        $this->manager->dropIndex($name, $indexName);
        $this->assertArrayNotHasKey($indexName, $this->manager->listIndexes($name));

        $this->connection->getDatabase()->dropCollection($name);
    }

    /**
     * Test dropCollection for a missing collection.
     *
     * MongoDB 6+ reports `ok: 1` even when the collection does not exist,
     * so dropCollection returns true (it is idempotent).
     *
     * @return void
     */
    public function testDropMissingCollection(): void
    {
        $name = 'sm_missing_' . uniqid();
        $this->connection->getDatabase()->dropCollection($name);

        $this->assertTrue($this->manager->dropCollection($name));
    }

    /**
     * Test listCollections excludes system collections by default.
     *
     * @return void
     */
    public function testListCollectionsExcludesSystem(): void
    {
        $collections = $this->manager->listCollections();
        $this->assertNotContains('system.version', $collections);

        $all = $this->manager->listCollections(true);
        $this->assertIsArray($all);
    }

    /**
     * Test renameCollection.
     *
     * @return void
     */
    public function testRenameCollection(): void
    {
        $from = 'sm_rename_from';
        $to = 'sm_rename_to';
        $this->connection->getDatabase()->dropCollection($from);
        $this->connection->getDatabase()->dropCollection($to);
        $this->manager->createCollection($from);

        $this->manager->renameCollection($from, $to);

        $collections = $this->manager->listCollections();
        $this->assertNotContains($from, $collections);
        $this->assertContains($to, $collections);

        $this->connection->getDatabase()->dropCollection($to);
    }

    /**
     * Build a connection backed by driver fakes.
     *
     * @param \MongoDB\Database $database Database fake
     * @param \MongoDB\Collection|null $collection Collection fake
     * @param \MongoDB\Client|null $client Client fake
     * @return \Crustum\Mongo\Database\Connection
     */
    protected function fakeConnection(
        Database $database,
        ?Collection $collection = null,
        ?Client $client = null,
    ): Connection {
        $driver = $this->createStub(MongoDriver::class);
        $driver->method('getDatabase')->willReturn($database);
        if ($collection instanceof Collection) {
            $driver->method('getCollection')->willReturn($collection);
        }
        if ($client instanceof Client) {
            $driver->method('getClient')->willReturn($client);
        }

        return new Connection(['name' => 'sm_fake', 'driver' => $driver]);
    }

    /**
     * Test setValidator forwards level and action options.
     *
     * @return void
     */
    public function testSetValidatorWithLevels(): void
    {
        $database = $this->createMock(Database::class);
        $database->expects($this->once())->method('command')->with([
            'collMod' => 'articles',
            'validator' => ['$jsonSchema' => ['bsonType' => 'object']],
            'validationLevel' => 'moderate',
            'validationAction' => 'warn',
        ]);

        $manager = new SchemaManager($this->fakeConnection($database));

        $this->assertTrue($manager->setValidator(
            'articles',
            ['$jsonSchema' => ['bsonType' => 'object']],
            'moderate',
            'warn',
        ));
    }

    /**
     * Test setValidatorObject forwards the validator document.
     *
     * @return void
     */
    public function testSetValidatorObject(): void
    {
        $database = $this->createMock(Database::class);
        $database->expects($this->once())->method('command')->with([
            'collMod' => 'articles',
            'validator' => [
                '$jsonSchema' => [
                    'bsonType' => 'object',
                    'properties' => ['title' => ['bsonType' => 'string']],
                    'additionalProperties' => true,
                ],
            ],
            'validationLevel' => 'strict',
        ]);

        $manager = new SchemaManager($this->fakeConnection($database));
        $validator = (new Validator())->field('title', ['bsonType' => 'string']);

        $this->assertTrue($manager->setValidatorObject('articles', $validator, 'strict'));
    }

    /**
     * Test getValidator returns null when the collection is unknown.
     *
     * @return void
     */
    public function testGetValidatorMissingCollection(): void
    {
        $database = $this->createStub(Database::class);
        $database->method('listCollections')->willReturn(new ArrayIterator([]));

        $manager = new SchemaManager($this->fakeConnection($database));

        $this->assertNull($manager->getValidator('missing'));
    }

    /**
     * Test createIndex accepts a single field name.
     *
     * @return void
     */
    public function testCreateIndexStringKey(): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('createIndex')
            ->with(['title' => 1], [])
            ->willReturn('title_1');

        $database = $this->createStub(Database::class);
        $manager = new SchemaManager($this->fakeConnection($database, $collection));

        $this->assertSame('title_1', $manager->createIndex('articles', 'title'));
    }

    /**
     * Test createIndexObject forwards key and options from the value object.
     *
     * @return void
     */
    public function testCreateIndexObject(): void
    {
        $index = new Index(
            'title_1',
            ['title' => 1],
            Index::UNIQUE,
            true,
            true,
            3600,
        );

        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('createIndex')
            ->with(['title' => 1], [
                'name' => 'title_1',
                'unique' => true,
                'sparse' => true,
                'expireAfterSeconds' => 3600,
            ])
            ->willReturn('title_1');

        $database = $this->createStub(Database::class);
        $manager = new SchemaManager($this->fakeConnection($database, $collection));

        $this->assertSame('title_1', $manager->createIndexObject('articles', $index));
    }

    /**
     * Test listCollections filters system collections only by default.
     *
     * @return void
     */
    public function testListCollectionsWithFakes(): void
    {
        $database = $this->createStub(Database::class);
        $database->method('listCollections')->willReturn(new ArrayIterator([
            new CollectionInfo(['name' => 'system.views', 'type' => 'view']),
            new CollectionInfo(['name' => 'users', 'type' => 'collection']),
            new CollectionInfo(['name' => 'articles', 'type' => 'collection']),
        ]));

        $manager = new SchemaManager($this->fakeConnection($database));

        $this->assertSame(['articles', 'users'], $manager->listCollections());
        $this->assertSame(
            ['articles', 'system.views', 'users'],
            $manager->listCollections(true),
        );
    }

    /**
     * Test renameCollection forwards dropTarget through the admin database.
     *
     * @return void
     */
    public function testRenameCollectionWithDropTarget(): void
    {
        $cursor = $this->createStub(CursorInterface::class);
        $cursor->method('toArray')->willReturn(['ok' => 1]);

        $admin = $this->createMock(Database::class);
        $admin->expects($this->once())->method('command')->with([
            'renameCollection' => 'testdb.articles',
            'to' => 'testdb.posts',
            'dropTarget' => true,
        ])->willReturn($cursor);

        $database = $this->createStub(Database::class);
        $database->method('getDatabaseName')->willReturn('testdb');

        $client = $this->createMock(Client::class);
        $client->expects($this->once())->method('selectDatabase')->with('admin')->willReturn($admin);

        $manager = new SchemaManager($this->fakeConnection($database, null, $client));

        $this->assertTrue($manager->renameCollection('articles', 'posts', true));
    }

    /**
     * Test search index management delegates to the collection.
     *
     * @return void
     */
    public function testSearchIndexes(): void
    {
        $definition = ['mappings' => ['dynamic' => true]];

        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('createSearchIndex')
            ->with($definition, ['name' => 'default'])
            ->willReturn('default');
        $collection->expects($this->once())->method('createSearchIndexes')
            ->with([['definition' => $definition, 'name' => 'other']])
            ->willReturn(['other']);
        $collection->expects($this->once())->method('listSearchIndexes')
            ->willReturn(new ArrayIterator([['name' => 'default']]));
        $collection->expects($this->once())->method('dropSearchIndex')->with('default');

        $database = $this->createStub(Database::class);
        $manager = new SchemaManager($this->fakeConnection($database, $collection));

        $this->assertSame('default', $manager->createSearchIndex('articles', $definition, ['name' => 'default']));
        $this->assertSame(
            ['other'],
            $manager->createSearchIndexes('articles', [['definition' => $definition, 'name' => 'other']]),
        );
        $this->assertSame([['name' => 'default']], $manager->listSearchIndexes('articles'));
        $manager->dropSearchIndex('articles', 'default');
        $this->addToAssertionCount(1);
    }
}
