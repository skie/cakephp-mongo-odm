<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Adapter;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Schema\SchemaManager;
use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Migration\BaseSeed;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;
use Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper;
use Crustum\Mongo\Migration\MigrationInterface;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use MongoDB\Collection as MongoCollection;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the AdapterWrapper delegation to the wrapped adapter.
 */
#[CoversClass(AdapterWrapper::class)]
class AdapterWrapperTest extends TestCase
{
    /**
     * Builds a pass-through wrapper around an in-memory fake.
     *
     * @return array{\Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper, \Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter}
     */
    protected function makeWrapper(): array
    {
        $fake = new FakeAdapter();
        $wrapper = new class ($fake) extends AdapterWrapper {
        };

        return [$wrapper, $fake];
    }

    /**
     * Test schema and collection accessors delegate.
     *
     * @return void
     */
    public function testAccessorsDelegate(): void
    {
        [$wrapper, $fake] = $this->makeWrapper();

        $this->assertSame($fake->getConnection(), $wrapper->getConnection());
        $this->assertInstanceOf(SchemaManager::class, $wrapper->getSchemaManager());
        $this->assertInstanceOf(MongoCollection::class, $wrapper->getCollection('mig_articles'));
        $this->assertSame($fake, $wrapper->getAdapter());
        $this->assertSame([], $wrapper->listCollections());
        $this->assertFalse($wrapper->hasCollection('mig_articles'));
        $this->assertNull($wrapper->getValidator('mig_articles'));
        $this->assertFalse($wrapper->hasValidator('mig_articles'));
        $this->assertSame([], $wrapper->getIndexes('mig_articles'));
        $this->assertFalse($wrapper->hasIndex('mig_articles', 'email_1'));
        $this->assertSame(AdapterInterface::MIGRATION_COLLECTION, $wrapper->getSchemaTableName());
    }

    /**
     * Test write operations delegate to the wrapped adapter.
     *
     * @return void
     */
    public function testWritesDelegate(): void
    {
        [$wrapper, $fake] = $this->makeWrapper();

        $wrapper->createCollection('mig_articles');
        $wrapper->setValidator('mig_articles', ['$jsonSchema' => ['bsonType' => 'object']]);
        $wrapper->createIndex('mig_articles', ['email' => 1]);
        $wrapper->renameField('mig_articles', 'email', 'mail');
        $wrapper->createView('mig_view', 'mig_articles', []);

        $this->assertArrayHasKey('mig_articles', $fake->collections);
        $this->assertArrayHasKey('mig_view', $fake->collections);

        $wrapper->dropIndex('mig_articles', 'email_1');
        $wrapper->dropView('mig_view');
        $wrapper->renameCollection('mig_articles', 'posts');
        $wrapper->dropCollection('posts');

        $this->assertSame([], array_keys($fake->collections));
    }

    /**
     * Test journal, seed, and transaction calls delegate.
     *
     * @return void
     */
    public function testJournalSeedAndTransactionsDelegate(): void
    {
        [$wrapper] = $this->makeWrapper();

        $migration = new class (20260811000000) extends BaseMigration {
        };
        $wrapper->migrated($migration, MigrationInterface::UP, 'a', 'b');
        $this->assertSame([20260811000000], $wrapper->getVersions());
        $this->assertCount(1, $wrapper->getVersionLog());
        $wrapper->unmigrated($migration);
        $this->assertSame([], $wrapper->getVersions());

        $wrapper->toggleBreakpoint($migration);
        $wrapper->setBreakpoint($migration);
        $wrapper->unsetBreakpoint($migration);
        $this->assertSame(0, $wrapper->resetAllBreakpoints());

        $this->assertFalse($wrapper->hasTransactions());
        $wrapper->beginTransaction();
        $wrapper->commitTransaction();
        $wrapper->rollbackTransaction();

        $seed = new class extends BaseSeed {
        };
        $this->assertSame([], $wrapper->getSeedLog());
        $wrapper->seedExecuted($seed, 'now');
        $this->assertCount(1, $wrapper->getSeedLog());
        $wrapper->removeSeedFromLog($seed);
        $this->assertSame([], $wrapper->getSeedLog());
    }

    /**
     * Test the wrapper can be re-pointed at another adapter with IO.
     *
     * @return void
     */
    public function testSetAdapterAndIo(): void
    {
        [$wrapper] = $this->makeWrapper();

        $io = new ConsoleIo(new StubConsoleOutput(), new StubConsoleOutput(), new StubConsoleInput([]));
        $this->assertSame($wrapper, $wrapper->setIo($io));
        $this->assertSame($io, $wrapper->getIo());

        $other = new FakeAdapter();
        $this->assertSame($wrapper, $wrapper->setAdapter($other));
        $this->assertSame($other, $wrapper->getAdapter());
    }

    /**
     * Test cleanupMissing delegates to the wrapped adapter.
     *
     * @return void
     */
    public function testCleanupMissingDelegates(): void
    {
        [$wrapper, $fake] = $this->makeWrapper();
        $fake->versions = [20260811000000, 20260812000000];

        $this->assertSame(1, $wrapper->cleanupMissing([20260811000000]));
        $this->assertSame([20260812000000], $fake->versions);
    }
}
