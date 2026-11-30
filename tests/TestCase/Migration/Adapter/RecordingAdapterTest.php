<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Adapter;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Adapter\AdapterWrapper;
use Crustum\Mongo\Migration\Db\Adapter\RecordingAdapter;
use Crustum\Mongo\Migration\Db\Plan\Intent;
use Crustum\Mongo\Migration\Migration\IrreversibleMigrationException;
use Crustum\Mongo\Migration\MigrationInterface;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the RecordingAdapter that reverses `change()` migrations.
 *
 * The recorder stores `Action` objects without executing them; inversion
 * replays captured pre-images through `Plan::executeInverse()`.
 */
#[CoversClass(RecordingAdapter::class)]
#[CoversClass(AdapterWrapper::class)]
#[CoversClass(Intent::class)]
#[CoversClass(CreateCollection::class)]
#[CoversClass(DropCollection::class)]
#[CoversClass(RenameCollection::class)]
#[CoversClass(AddIndex::class)]
#[CoversClass(DropIndex::class)]
#[CoversClass(SetValidator::class)]
class RecordingAdapterTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter
     */
    protected FakeAdapter $fake;

    /**
     * @var \Crustum\Mongo\Migration\Db\Adapter\RecordingAdapter
     */
    protected RecordingAdapter $recording;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeAdapter();
        $this->recording = new RecordingAdapter($this->fake);
    }

    /**
     * Test createCollection is recorded without executing, reversed to drop.
     *
     * @return void
     */
    public function testCreateCollectionIsReversedToDrop(): void
    {
        $this->recording->createCollection('mig_articles');

        $this->assertSame([], $this->fake->calls);
        $this->assertSame([], array_keys($this->fake->collections));

        $this->recording->executeInvertedCommands();

        $this->assertSame([['dropCollection', ['mig_articles']]], $this->fake->calls);
        $this->assertArrayNotHasKey('mig_articles', $this->fake->collections);
    }

    /**
     * Test dropCollection restores the captured validator and indexes.
     *
     * @return void
     */
    public function testDropCollectionRestoresSnapshot(): void
    {
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];
        $this->fake->createCollection('mig_articles');
        $this->fake->setValidator('mig_articles', $validator);
        $this->fake->createIndex('mig_articles', ['email' => 1], ['unique' => true]);
        $this->fake->calls = [];

        $this->recording->dropCollection('mig_articles');
        $this->recording->executeInvertedCommands();

        $this->assertArrayHasKey('mig_articles', $this->fake->collections);
        $this->assertSame($validator, $this->fake->collections['mig_articles']['validator']);
        $this->assertSame(
            ['email' => 1],
            $this->fake->collections['mig_articles']['indexes']['email_1']['key'],
        );
        $this->assertTrue($this->fake->collections['mig_articles']['indexes']['email_1']['unique']);
    }

    /**
     * Test dropping a missing collection cannot be inverted.
     *
     * @return void
     */
    public function testDropMissingCollectionThrows(): void
    {
        $this->recording->dropCollection('mig_missing');

        $this->expectException(IrreversibleMigrationException::class);
        $this->recording->executeInvertedCommands();
    }

    /**
     * Test renameCollection is reversed by swapping the names.
     *
     * @return void
     */
    public function testRenameCollectionIsReversed(): void
    {
        $this->fake->createCollection('mig_articles');
        $this->recording->renameCollection('mig_articles', 'posts');

        $this->recording->executeInvertedCommands();

        $this->assertSame(
            [['renameCollection', ['posts', 'mig_articles', false]]],
            array_values(array_filter(
                $this->fake->calls,
                static fn(array $call): bool => $call[0] === 'renameCollection',
            )),
        );
        $this->assertArrayHasKey('mig_articles', $this->fake->collections);
        $this->assertArrayNotHasKey('posts', $this->fake->collections);
    }

    /**
     * Test createIndex is recorded with its generated name and reversed to dropIndex.
     *
     * @return void
     */
    public function testCreateIndexIsReversedToDropIndex(): void
    {
        $indexName = $this->recording->createIndex('mig_articles', ['author_id' => 1]);

        $this->assertSame('author_id_1', $indexName);
        $this->assertSame([], $this->fake->calls);

        $this->recording->executeInvertedCommands();

        $this->assertSame([['dropIndex', ['mig_articles', 'author_id_1']]], $this->fake->calls);
    }

    /**
     * Test createIndex uses an explicit name option.
     *
     * @return void
     */
    public function testCreateIndexUsesExplicitName(): void
    {
        $indexName = $this->recording->createIndex('mig_articles', ['author_id' => 1], ['name' => 'author_idx']);

        $this->assertSame('author_idx', $indexName);

        $this->recording->executeInvertedCommands();

        $this->assertSame([['dropIndex', ['mig_articles', 'author_idx']]], $this->fake->calls);
    }

    /**
     * Test setValidator restores the previously captured validator.
     *
     * @return void
     */
    public function testSetValidatorRestoresPrevious(): void
    {
        $previous = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];
        $this->fake->createCollection('mig_articles');
        $this->fake->setValidator('mig_articles', $previous);
        $this->fake->calls = [];

        $next = [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => ['name' => ['bsonType' => 'string']],
                'additionalProperties' => true,
            ],
        ];
        $this->recording->setValidator('mig_articles', $next);
        $this->recording->executeInvertedCommands();

        $setCalls = array_values(array_filter(
            $this->fake->calls,
            static fn(array $call): bool => $call[0] === 'setValidator',
        ));
        $this->assertSame([['setValidator', ['mig_articles', $previous]]], $setCalls);
        $this->assertSame($previous, $this->fake->collections['mig_articles']['validator']);
    }

    /**
     * Test dropIndex with a captured definition recreates it on inverse.
     *
     * @return void
     */
    public function testDropIndexWithCaptureIsReversed(): void
    {
        $this->fake->createCollection('mig_articles');
        $this->fake->createIndex('mig_articles', ['email' => 1], ['unique' => true]);
        $this->fake->calls = [];

        $this->recording->dropIndex('mig_articles', 'email_1');
        $this->recording->executeInvertedCommands();

        $this->assertSame(
            ['email' => 1],
            $this->fake->collections['mig_articles']['indexes']['email_1']['key'],
        );
        $this->assertTrue($this->fake->collections['mig_articles']['indexes']['email_1']['unique']);
    }

    /**
     * Test dropIndex without a captured definition cannot be inverted.
     *
     * @return void
     */
    public function testDropIndexWithoutCaptureThrows(): void
    {
        $this->fake->createCollection('mig_articles');
        $this->recording->dropIndex('mig_articles', 'ghost_1');

        $this->expectException(IrreversibleMigrationException::class);
        $this->recording->executeInvertedCommands();
    }

    /**
     * Test the recording executes multiple commands in reverse order.
     *
     * @return void
     */
    public function testCommandsExecuteInReverseOrder(): void
    {
        $this->recording->createCollection('mig_articles');
        $this->recording->createCollection('posts');

        $this->recording->executeInvertedCommands();

        $this->assertSame(
            [
                ['dropCollection', ['posts']],
                ['dropCollection', ['mig_articles']],
            ],
            $this->fake->calls,
        );
    }

    /**
     * Test getInvertedCommands returns an inspectable intent in reverse.
     *
     * @return void
     */
    public function testGetInvertedCommands(): void
    {
        $this->recording->createCollection('mig_articles');
        $this->recording->renameCollection('mig_articles', 'posts');

        $intent = $this->recording->getInvertedCommands();
        $actions = $intent->getActions();

        $this->assertCount(2, $actions);
        $this->assertInstanceOf(RenameCollection::class, $actions[0]);
        $this->assertSame('posts', $actions[0]->getFrom());
        $this->assertSame('mig_articles', $actions[0]->getTo());
        $this->assertInstanceOf(DropCollection::class, $actions[1]);
    }

    /**
     * Test getInvertedCommands restores a dropped collection from its snapshot.
     *
     * @return void
     */
    public function testGetInvertedCommandsDropRestoresSnapshot(): void
    {
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];
        $this->fake->createCollection('mig_articles');
        $this->fake->setValidator('mig_articles', $validator);
        $this->fake->createIndex('mig_articles', ['email' => 1], ['unique' => true]);

        $this->recording->dropCollection('mig_articles');

        $actions = $this->recording->getInvertedCommands()->getActions();

        $this->assertInstanceOf(CreateCollection::class, $actions[0]);
        $this->assertInstanceOf(SetValidator::class, $actions[1]);
        $this->assertSame($validator, $actions[1]->getValidator());
        $this->assertInstanceOf(AddIndex::class, $actions[2]);
        $this->assertSame(['email' => 1], $actions[2]->getKey());
    }

    /**
     * Test getInvertedCommands throws for a missing collection drop.
     *
     * @return void
     */
    public function testGetInvertedCommandsDropMissingThrows(): void
    {
        $this->recording->dropCollection('mig_missing');

        $this->expectException(IrreversibleMigrationException::class);
        $this->expectExceptionMessage('Cannot reverse a "Crustum\\Mongo\\Migration\\Db\\Action\\DropCollection" command');
        $this->recording->getInvertedCommands();
    }

    /**
     * Test getInvertedCommands throws for a view drop.
     *
     * Mongo views have no captured definition, so the drop is irreversible.
     *
     * @return void
     */
    public function testGetInvertedCommandsDropViewThrows(): void
    {
        $this->recording->dropView('mig_view');

        $this->expectException(IrreversibleMigrationException::class);
        $this->recording->getInvertedCommands();
    }

    /**
     * Test getInvertedCommands with no recorded commands is an empty intent.
     *
     * @return void
     */
    public function testGetInvertedCommandsEmpty(): void
    {
        $this->assertSame([], $this->recording->getInvertedCommands()->getActions());
    }

    /**
     * Test createView records and reverses to dropView.
     *
     * @return void
     */
    public function testCreateViewIsReversedToDropView(): void
    {
        $pipeline = [['$match' => ['published' => true]]];
        $this->recording->createView('mig_published', 'mig_articles', $pipeline);

        $this->assertSame([], $this->fake->calls);

        $this->recording->executeInvertedCommands();

        $this->assertSame([['dropView', ['mig_published']]], $this->fake->calls);
        $this->assertArrayNotHasKey('mig_published', $this->fake->collections);
    }

    /**
     * Test renameField records and reverses by swapping the names.
     *
     * @return void
     */
    public function testRenameFieldIsReversed(): void
    {
        $this->fake->createCollection('mig_articles');
        $this->recording->renameField('mig_articles', 'name', 'full_name');

        $this->recording->executeInvertedCommands();

        $this->assertSame(
            [['renameField', ['mig_articles', 'full_name', 'name']]],
            array_values(array_filter(
                $this->fake->calls,
                static fn(array $call): bool => $call[0] === 'renameField',
            )),
        );
    }

    /**
     * Test getCommands returns the recorded forward actions.
     *
     * @return void
     */
    public function testGetCommands(): void
    {
        $this->recording->createCollection('mig_articles');

        $commands = $this->recording->getCommands();
        $this->assertCount(1, $commands);
        $this->assertInstanceOf(CreateCollection::class, $commands[0]);
    }

    /**
     * Test executeInvertedCommands with no recorded commands is a no-op.
     *
     * @return void
     */
    public function testExecuteInvertedCommandsEmpty(): void
    {
        $this->recording->executeInvertedCommands();

        $this->assertSame([], $this->fake->calls);
    }

    /**
     * Test journal and breakpoint calls delegate to the wrapped adapter.
     *
     * @return void
     */
    public function testJournalDelegatesToWrappedAdapter(): void
    {
        $migration = new class (20260811000000) extends BaseMigration {
        };

        $this->fake->versions = [20260811000000];
        $this->fake->versionLog[20260811000000] = ['version' => 20260811000000, 'migration_name' => 'X'];

        $this->assertSame([20260811000000], $this->recording->getVersions());
        $this->assertSame([20260811000000], array_keys($this->recording->getVersionLog()));

        $this->recording->migrated($migration, MigrationInterface::UP, 'now', 'then');
        $this->assertContains(20260811000000, $this->fake->versions);

        $this->recording->setBreakpoint($migration);
        $this->assertSame(1, $this->fake->breakpoints[20260811000000]);

        $this->recording->toggleBreakpoint($migration);
        $this->assertSame(0, $this->fake->breakpoints[20260811000000]);

        $this->recording->unsetBreakpoint($migration);
        $this->assertSame(0, $this->fake->breakpoints[20260811000000]);

        $this->fake->breakpoints[20260811000000] = 1;
        $this->assertSame(1, $this->recording->resetAllBreakpoints());
    }

    /**
     * Test transaction methods delegate to the wrapped adapter.
     *
     * @return void
     */
    public function testTransactionsDelegate(): void
    {
        $this->fake->transactionSupport = true;

        $this->assertTrue($this->recording->hasTransactions());

        $this->recording->beginTransaction();
        $this->recording->commitTransaction();
        $this->recording->rollbackTransaction();

        $this->assertSame('beginTransaction', $this->fake->calls[1][0]);
        $this->assertSame('commitTransaction', $this->fake->calls[2][0]);
        $this->assertSame('rollbackTransaction', $this->fake->calls[3][0]);
    }

    /**
     * Test getAdapter returns the decorated adapter.
     *
     * @return void
     */
    public function testGetAdapter(): void
    {
        $this->assertSame($this->fake, $this->recording->getAdapter());
    }
}
