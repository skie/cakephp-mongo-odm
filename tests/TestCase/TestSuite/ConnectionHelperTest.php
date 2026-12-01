<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\TestSuite;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\TestSuite\ConnectionHelper;
use MongoDB\Database;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use Throwable;

/**
 * Tests the Mongo test connection helper.
 */
#[CoversClass(ConnectionHelper::class)]
class ConnectionHelperTest extends TestCase
{
    /**
     * Live `test_mongo` handle, or null when Mongo is unavailable.
     *
     * @var \Crustum\Mongo\Database\Connection|null
     */
    private ?Connection $mongo = null;

    /**
     * Probe collections created by the database tests.
     *
     * @var list<string>
     */
    private array $probeCollections = [];

    /**
     * Aliases present before the test, restored afterwards.
     *
     * @var array<string, string>
     */
    private array $aliasesBefore = [];

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->aliasesBefore = ConnectionManager::aliases();

        try {
            $connection = ConnectionManager::get('test_mongo');
            assert($connection instanceof Connection);
            $connection->getDatabase()->command(['ping' => 1]);
            $this->mongo = $connection;
        } catch (Throwable) {
            $this->mongo = null;
        }
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        if ($this->mongo instanceof Connection) {
            foreach ($this->probeCollections as $collection) {
                try {
                    $this->mongo->getDatabase()->dropCollection($collection);
                } catch (Throwable) {
                }
            }
        }
        $this->probeCollections = [];

        foreach (ConnectionManager::aliases() as $alias => $source) {
            if (!array_key_exists($alias, $this->aliasesBefore)) {
                ConnectionManager::dropAlias($alias);
            }
        }

        parent::tearDown();
    }

    /**
     * Aliases are added for every non-test connection.
     *
     * Mirrors `Cake\TestSuite\ConnectionHelper`: the app name resolves to
     * its `test_` counterpart.
     *
     * @return void
     */
    public function testAddTestAliases(): void
    {
        ConnectionManager::setConfig('probe_source', ['url' => 'sqlite:///:memory:']);
        ConnectionManager::setConfig('test_probe_source', ['url' => 'sqlite:///:memory:']);

        ConnectionHelper::addTestAliases();

        $this->assertSame(
            ConnectionManager::get('test_probe_source'),
            ConnectionManager::get('probe_source'),
        );
    }

    /**
     * Standalone `test_` connections resolve under their app name too.
     *
     * @return void
     */
    public function testAddTestAliasesForTestOnlyConnection(): void
    {
        ConnectionManager::setConfig('test_probe_thing', ['url' => 'sqlite:///:memory:']);

        ConnectionHelper::addTestAliases();

        $this->assertSame(
            ConnectionManager::get('test_probe_thing'),
            ConnectionManager::get('probe_thing'),
        );
    }

    /**
     * Existing `test_` connections are aliased back without overriding config.
     *
     * @return void
     */
    public function testAddTestAliasesKeepsTestConnections(): void
    {
        ConnectionHelper::addTestAliases();

        $this->assertSame(
            ConnectionManager::get('mongo'),
            ConnectionManager::get('test_mongo'),
        );
    }

    /**
     * Explicit collection lists can be dropped without touching the rest.
     *
     * @return void
     */
    public function testDropCollections(): void
    {
        if (!$this->mongo instanceof Connection) {
            $this->markTestSkipped('Live MongoDB (test_mongo) is not available.');
        }

        $database = $this->mongo->getDatabase();
        $this->probeCollections[] = $keep = 'th_probe_keep';
        $this->probeCollections[] = $drop = 'th_probe_drop';
        $database->selectCollection($keep)->insertOne(['_id' => 1]);
        $database->selectCollection($drop)->insertOne(['_id' => 1]);

        ConnectionHelper::dropCollections('test_mongo', [$drop]);

        $names = $this->collectionNames($database);
        $this->assertNotContains($drop, $names);
        $this->assertContains($keep, $names);
    }

    /**
     * Truncating empties collections but keeps them around.
     *
     * @return void
     */
    public function testTruncateCollections(): void
    {
        if (!$this->mongo instanceof Connection) {
            $this->markTestSkipped('Live MongoDB (test_mongo) is not available.');
        }

        $database = $this->mongo->getDatabase();
        $this->probeCollections[] = $name = 'th_probe_truncate';
        $database->selectCollection($name)->insertOne(['_id' => 1]);

        ConnectionHelper::truncateCollections('test_mongo', [$name]);

        $this->assertContains($name, $this->collectionNames($database));
        $this->assertSame(0, $database->selectCollection($name)->countDocuments());
    }

    /**
     * @param \MongoDB\Database $database
     * @return list<string>
     */
    private function collectionNames(Database $database): array
    {
        $method = new ReflectionMethod(ConnectionHelper::class, 'collectionNames');
        /** @var list<string> $names */
        $names = $method->invoke(null, $database);

        return $names;
    }
}
