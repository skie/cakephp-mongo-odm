<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Adapter;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Schema\SchemaManager;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;
use Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper;
use Crustum\Mongo\Migration\MigrationInterface;
use Crustum\Mongo\Migration\SeedInterface;
use MongoDB\Collection;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests that the adapter wrapper proxies every call to the inner adapter.
 */
#[CoversClass(AdapterWrapper::class)]
class AdapterWrapperTest extends TestCase
{
    /**
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface|null $adapter
     * @return array{0: \Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper, 1: \PHPUnit\Framework\MockObject\MockObject&\Crustum\Mongo\Migration\Db\Adapter\AdapterInterface}
     */
    private function wrapper(?AdapterInterface $adapter = null): array
    {
        $inner = $adapter ?? $this->createMock(AdapterInterface::class);
        $wrapper = new class ($inner) extends AdapterWrapper {
        };

        return [$wrapper, $inner];
    }

    /**
     * Test construction and adapter/io accessors.
     *
     * @return void
     */
    public function testConstructorAndAccessors(): void
    {
        $inner = $this->createStub(AdapterInterface::class);
        $wrapper = new class ($inner) extends AdapterWrapper {
        };

        $this->assertSame($inner, $wrapper->getAdapter());
        $this->assertNull($wrapper->getIo());

        $other = $this->createStub(AdapterInterface::class);
        $this->assertSame($wrapper, $wrapper->setAdapter($other));
        $this->assertSame($other, $wrapper->getAdapter());

        $io = new ConsoleIo(new StubConsoleOutput(), new StubConsoleOutput());
        $this->assertSame($wrapper, $wrapper->setIo($io));
        $this->assertSame($io, $wrapper->getIo());
    }

    /**
     * Test collection management calls are proxied.
     *
     * @return void
     */
    public function testDelegatesCollectionManagement(): void
    {
        [$wrapper, $inner] = $this->wrapper();

        $connection = $this->createStub(Connection::class);
        $inner->method('getConnection')->willReturn($connection);
        $this->assertSame($connection, $wrapper->getConnection());

        $manager = $this->createStub(SchemaManager::class);
        $inner->method('getSchemaManager')->willReturn($manager);
        $this->assertSame($manager, $wrapper->getSchemaManager());

        $collection = $this->createStub(Collection::class);
        $inner->expects($this->once())->method('getCollection')->with('articles')->willReturn($collection);
        $this->assertSame($collection, $wrapper->getCollection('articles'));

        $inner->method('listCollections')->willReturn(['articles']);
        $this->assertSame(['articles'], $wrapper->listCollections());

        $inner->expects($this->once())->method('hasCollection')->with('articles')->willReturn(true);
        $this->assertTrue($wrapper->hasCollection('articles'));

        $inner->expects($this->once())->method('createCollection')->with('articles', ['capped' => true]);
        $wrapper->createCollection('articles', ['capped' => true]);

        $inner->expects($this->once())->method('dropCollection')->with('articles');
        $wrapper->dropCollection('articles');

        $inner->expects($this->once())->method('renameCollection')->with('a', 'b', true);
        $wrapper->renameCollection('a', 'b', true);
    }

    /**
     * Test index calls are proxied.
     *
     * @return void
     */
    public function testDelegatesIndexes(): void
    {
        [$wrapper, $inner] = $this->wrapper();

        $inner->expects($this->once())->method('createIndex')->with('articles', ['title' => 1], [])->willReturn('title_1');
        $this->assertSame('title_1', $wrapper->createIndex('articles', ['title' => 1]));

        $inner->expects($this->once())->method('dropIndex')->with('articles', 'title_1');
        $wrapper->dropIndex('articles', 'title_1');

        $inner->expects($this->once())->method('getIndexes')->with('articles')->willReturn([['name' => 'title_1']]);
        $this->assertSame([['name' => 'title_1']], $wrapper->getIndexes('articles'));

        $inner->expects($this->once())->method('hasIndex')->with('articles', 'title_1')->willReturn(true);
        $this->assertTrue($wrapper->hasIndex('articles', 'title_1'));
    }

    /**
     * Test validator calls are proxied.
     *
     * @return void
     */
    public function testDelegatesValidators(): void
    {
        [$wrapper, $inner] = $this->wrapper();

        $inner->expects($this->once())
            ->method('setValidator')
            ->with('articles', ['a' => 1], 'strict', 'error');
        $wrapper->setValidator('articles', ['a' => 1], 'strict', 'error');

        $inner->expects($this->once())->method('getValidator')->with('articles')->willReturn(['a' => 1]);
        $this->assertSame(['a' => 1], $wrapper->getValidator('articles'));

        $inner->expects($this->once())->method('hasValidator')->with('articles')->willReturn(false);
        $this->assertFalse($wrapper->hasValidator('articles'));
    }

    /**
     * Test version and migration state calls are proxied.
     *
     * @return void
     */
    public function testDelegatesVersions(): void
    {
        [$wrapper, $inner] = $this->wrapper();
        $migration = $this->createStub(MigrationInterface::class);

        $inner->method('getSchemaTableName')->willReturn('migrations');
        $this->assertSame('migrations', $wrapper->getSchemaTableName());

        $inner->method('getVersions')->willReturn([1, 2]);
        $this->assertSame([1, 2], $wrapper->getVersions());

        $inner->method('getVersionLog')->willReturn(['version' => 1]);
        $this->assertSame(['version' => 1], $wrapper->getVersionLog());

        $inner->expects($this->once())->method('migrated')->with($migration, 'up', 's', 'e');
        $this->assertSame($wrapper, $wrapper->migrated($migration, 'up', 's', 'e'));

        $inner->expects($this->once())->method('unmigrated')->with($migration);
        $this->assertSame($wrapper, $wrapper->unmigrated($migration));

        $inner->expects($this->once())->method('toggleBreakpoint')->with($migration);
        $this->assertSame($wrapper, $wrapper->toggleBreakpoint($migration));

        $inner->expects($this->once())->method('setBreakpoint')->with($migration);
        $this->assertSame($wrapper, $wrapper->setBreakpoint($migration));

        $inner->expects($this->once())->method('unsetBreakpoint')->with($migration);
        $this->assertSame($wrapper, $wrapper->unsetBreakpoint($migration));

        $inner->method('resetAllBreakpoints')->willReturn(3);
        $this->assertSame(3, $wrapper->resetAllBreakpoints());

        $inner->expects($this->once())->method('cleanupMissing')->with([1])->willReturn(1);
        $this->assertSame(1, $wrapper->cleanupMissing([1]));

        $inner->expects($this->once())->method('renameField')->with('articles', 'a', 'b');
        $wrapper->renameField('articles', 'a', 'b');
    }

    /**
     * Test view calls are proxied.
     *
     * @return void
     */
    public function testDelegatesViews(): void
    {
        [$wrapper, $inner] = $this->wrapper();

        $inner->expects($this->once())->method('createView')->with('v', 'articles', [], []);
        $wrapper->createView('v', 'articles', []);

        $inner->expects($this->once())->method('dropView')->with('v');
        $wrapper->dropView('v');
    }

    /**
     * Test transaction calls are proxied.
     *
     * @return void
     */
    public function testDelegatesTransactions(): void
    {
        [$wrapper, $inner] = $this->wrapper();

        $inner->expects($this->once())->method('beginTransaction');
        $wrapper->beginTransaction();

        $inner->expects($this->once())->method('commitTransaction');
        $wrapper->commitTransaction();

        $inner->expects($this->once())->method('rollbackTransaction');
        $wrapper->rollbackTransaction();

        $inner->method('hasTransactions')->willReturn(false);
        $this->assertFalse($wrapper->hasTransactions());
    }

    /**
     * Test seed log calls are proxied.
     *
     * @return void
     */
    public function testDelegatesSeeds(): void
    {
        [$wrapper, $inner] = $this->wrapper();
        $seed = $this->createStub(SeedInterface::class);

        $inner->method('getSeedLog')->willReturn(['seed' => 1]);
        $this->assertSame(['seed' => 1], $wrapper->getSeedLog());

        $inner->expects($this->once())->method('seedExecuted')->with($seed, 'now');
        $this->assertSame($wrapper, $wrapper->seedExecuted($seed, 'now'));

        $inner->expects($this->once())->method('removeSeedFromLog')->with($seed);
        $this->assertSame($wrapper, $wrapper->removeSeedFromLog($seed));
    }
}
