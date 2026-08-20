<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Command;

use Cake\Cache\Cache;
use Cake\Console\CommandInterface;
use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\Command\MongoSchemaCacheBuildCommand;
use Crustum\Mongo\Command\MongoSchemaCacheClearCommand;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\CachedSchemaCollection;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * MongoSchemaCacheCommands test.
 *
 * @ported-from \Cake\Test\TestCase\Command\SchemaCacheCommandsTest
 */
#[CoversClass(MongoSchemaCacheBuildCommand::class)]
#[CoversClass(MongoSchemaCacheClearCommand::class)]
class MongoSchemaCacheCommandsTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Connection
     */
    protected Connection $connection;

    /**
     * @var string
     */
    protected string $cacheConfigName = 'mongo_test_schema_cache';

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (Cache::getConfig($this->cacheConfigName) !== null) {
            Cache::drop($this->cacheConfigName);
        }

        Cache::setConfig($this->cacheConfigName, ['className' => 'Array']);

        $this->connection = ConnectionManager::get('mongo');
        $this->connection->cacheMetadata($this->cacheConfigName);
    }

    /**
     * Tear down after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->connection->cacheMetadata(false);
        Cache::drop($this->cacheConfigName);
        parent::tearDown();
    }

    /**
     * Test that build enables the cache if it was disabled.
     *
     * @return void
     */
    public function testBuildEnablesMetadataCache(): void
    {
        $this->connection->cacheMetadata(false);

        $this->exec('mongo schema_cache build --connection mongo');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertInstanceOf(CachedSchemaCollection::class, $this->connection->getSchemaCollection());
    }

    /**
     * Test build() with no args.
     *
     * @return void
     */
    public function testBuildNoArgs(): void
    {
        $collectionName = 'test_cmd_build';
        $this->connection->getCollection($collectionName)->insertOne(['test' => 'data']);

        $this->exec('mongo schema_cache build --connection mongo');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * Test build() with a collection name.
     *
     * @return void
     */
    public function testBuildNamedCollection(): void
    {
        $collectionName = 'test_cmd_build_named';
        $this->connection->getCollection($collectionName)->insertOne(['test' => 'data']);

        $this->exec('mongo schema_cache build --connection mongo ' . $collectionName);
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * Test build() with a nonexistent connection name.
     *
     * @return void
     */
    public function testBuildInvalidConnection(): void
    {
        $this->exec('mongo schema_cache build --connection nonexistent');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
    }

    /**
     * Test that clear enables the cache if it was disabled.
     *
     * @return void
     */
    public function testClearEnablesMetadataCache(): void
    {
        $this->connection->cacheMetadata(false);

        $this->exec('mongo schema_cache clear --connection mongo');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertInstanceOf(CachedSchemaCollection::class, $this->connection->getSchemaCollection());
    }

    /**
     * Test clear() with no args.
     *
     * @return void
     */
    public function testClearNoArgs(): void
    {
        $collectionName = 'test_cmd_clear';
        $this->connection->getCollection($collectionName)->insertOne(['test' => 'data']);

        $this->exec('mongo schema_cache clear --connection mongo');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * Test clear() with a collection name.
     *
     * @return void
     */
    public function testClearNamedCollection(): void
    {
        $collectionName = 'test_cmd_clear_named';
        $this->connection->getCollection($collectionName)->insertOne(['test' => 'data']);

        $this->exec('mongo schema_cache clear --connection mongo ' . $collectionName);
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * Test clear() with an invalid connection name.
     *
     * @return void
     */
    public function testClearInvalidConnection(): void
    {
        $this->exec('mongo schema_cache clear --connection nonexistent');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
    }
}
