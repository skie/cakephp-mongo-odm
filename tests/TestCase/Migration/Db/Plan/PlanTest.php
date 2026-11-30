<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Plan;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Schema\SchemaManager;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\CreateView;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\DropView;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Plan\CollectionAlter;
use Crustum\Mongo\Migration\Db\Plan\Intent;
use Crustum\Mongo\Migration\Db\Plan\Plan;
use Crustum\Mongo\Migration\Db\ViewDefinition;
use Crustum\Mongo\Migration\Migration\IrreversibleMigrationException;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the Db\Plan\Plan conflict resolution and execution ordering.
 */
#[CoversClass(Plan::class)]
#[CoversClass(Intent::class)]
#[CoversClass(AddField::class)]
#[CoversClass(AddIndex::class)]
#[CoversClass(ChangeField::class)]
#[CoversClass(CreateCollection::class)]
#[CoversClass(DropCollection::class)]
#[CoversClass(DropIndex::class)]
#[CoversClass(RemoveField::class)]
#[CoversClass(RenameField::class)]
#[CoversClass(SetValidator::class)]
#[CoversClass(CreateView::class)]
#[CoversClass(DropView::class)]
#[CoversClass(ViewDefinition::class)]
#[CoversClass(CollectionAlter::class)]
class PlanTest extends TestCase
{
    /**
     * Test addIndex + dropIndex for the same index are a net no-op.
     *
     * @return void
     */
    public function testAddThenDropIndexIsNoop(): void
    {
        $intent = new Intent();
        $intent->addAction(new AddIndex('mig_articles', 'author_id_1', ['author_id' => 1]));
        $intent->addAction(new DropIndex('mig_articles', 'author_id_1'));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertNotContains('createIndex', $methods);
        $this->assertNotContains('dropIndex', $methods);
    }

    /**
     * Test dropIndex followed by addIndex for the same name is also a no-op.
     *
     * @return void
     */
    public function testDropThenAddIndexIsNoop(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropIndex('mig_articles', 'author_id_1'));
        $intent->addAction(new AddIndex('mig_articles', 'author_id_1', ['author_id' => 1]));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertNotContains('createIndex', $methods);
        $this->assertNotContains('dropIndex', $methods);
    }

    /**
     * Test a dropCollection cancels every other action for that collection.
     *
     * @return void
     */
    public function testDropCollectionCancelsOthers(): void
    {
        $intent = new Intent();
        $intent->addAction(new CreateCollection('mig_articles', []));
        $intent->addAction(new AddField('mig_articles', 'name', 'string'));
        $intent->addAction(new AddIndex('mig_articles', 'author_id_1', ['author_id' => 1]));
        $intent->addAction(new DropCollection('mig_articles'));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertSame(['dropCollection'], $methods);
    }

    /**
     * Test declared fields build the collection validator.
     *
     * @return void
     */
    public function testFieldsBuildValidator(): void
    {
        $intent = new Intent();
        $intent->addAction(new CreateCollection('mig_articles', []));
        $intent->addAction(new AddField('mig_articles', 'name', 'string'));
        $intent->addAction(new AddField('mig_articles', 'author_id', 'objectid'));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $validator = $fake->collections['mig_articles']['validator'];
        $this->assertSame('object', $validator['$jsonSchema']['bsonType']);
        $this->assertSame('string', $validator['$jsonSchema']['properties']['name']['bsonType']);
        $this->assertSame('objectId', $validator['$jsonSchema']['properties']['author_id']['bsonType']);
    }

    /**
     * Test drop+recreate with different options executes both, drop first.
     *
     * A replace is not a no-op: the old index drops before the new one
     * with different options is created.
     *
     * @return void
     */
    public function testDropRecreateWithDifferentOptionsExecutesBoth(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropIndex('mig_articles', 'email_1', ['email' => 1]));
        $intent->addAction(new AddIndex('mig_articles', 'email_1', ['email' => 1], ['unique' => true]));

        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $dropPos = array_search('dropIndex', $methods, true);
        $createPos = array_search('createIndex', $methods, true);
        $this->assertNotFalse($dropPos);
        $this->assertNotFalse($createPos);
        $this->assertLessThan($createPos, $dropPos);
    }

    /**
     * Test drop+recreate with identical definition still cancels.
     *
     * @return void
     */
    public function testIdenticalDropRecreateCancels(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropIndex(
            'mig_articles',
            'email_1',
            ['email' => 1],
            ['unique' => true],
        ));
        $intent->addAction(new AddIndex('mig_articles', 'email_1', ['email' => 1], ['unique' => true]));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertNotContains('createIndex', $methods);
        $this->assertNotContains('dropIndex', $methods);
    }

    /**
     * Test execute() performs no reads.
     *
     * A fake that throws on every read path must still execute a
     * create-with-fields intent: validators were folded at plan time.
     *
     * @return void
     */
    public function testExecutePerformsNoReads(): void
    {
        $fake = new class extends FakeAdapter {
            public function hasCollection(string $name): bool
            {
                throw new RuntimeException('read: hasCollection');
            }

            public function getValidator(string $name): ?array
            {
                throw new RuntimeException('read: getValidator');
            }

            public function getIndexes(string $name): array
            {
                throw new RuntimeException('read: getIndexes');
            }

            public function getSchemaManager(): SchemaManager
            {
                throw new RuntimeException('read: getSchemaManager');
            }
        };

        $intent = new Intent();
        $intent->addAction(new CreateCollection('mig_articles', []));
        $intent->addAction(new AddField('mig_articles', 'name', 'string'));
        $intent->addAction(new AddIndex('mig_articles', 'name_1', ['name' => 1]));

        (new Plan($intent))->execute($fake);

        $validator = $fake->collections['mig_articles']['validator'];
        $this->assertSame('string', $validator['$jsonSchema']['properties']['name']['bsonType']);
        $this->assertArrayHasKey('name_1', $fake->collections['mig_articles']['indexes']);
    }

    /**
     * Test field renames execute a data rename after the validator write.
     *
     * @return void
     */
    public function testFieldRenameExecutesDataRename(): void
    {
        $intent = new Intent();
        $intent->addAction(new RenameField('mig_articles', 'name', 'full_name'));

        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertContains('setValidator', $methods);
        $this->assertContains('renameField', $methods);
        $this->assertLessThan(
            array_search('renameField', $methods, true),
            array_search('setValidator', $methods, true),
        );
    }

    /**
     * Test executeInverse() restores the validator and index pre-images.
     *
     * @return void
     */
    public function testExecuteInverseRestoresPreImages(): void
    {
        $previous = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];
        $next = [
            '$jsonSchema' => [
                'bsonType' => 'object',
                'properties' => ['email' => ['bsonType' => 'string']],
                'additionalProperties' => true,
            ],
        ];

        $intent = new Intent();
        $intent->addAction(new SetValidator('mig_articles', $next, $previous, true));
        $intent->addAction(new DropIndex('mig_articles', 'email_1', ['email' => 1], ['unique' => true]));
        $intent->addAction(new AddIndex('mig_articles', 'age_1', ['age' => 1]));

        $fake = new FakeAdapter();
        $fake->createCollection('mig_articles');
        (new Plan($intent))->executeInverse($fake);

        $this->assertSame($previous, $fake->collections['mig_articles']['validator']);
        $this->assertSame(
            ['key' => ['email' => 1], 'unique' => true, 'name' => 'email_1'],
            $fake->collections['mig_articles']['indexes']['email_1'],
        );
        $this->assertArrayNotHasKey('age_1', $fake->collections['mig_articles']['indexes'] ?? []);
    }

    /**
     * Test executeInverse() throws without a validator pre-image.
     *
     * @return void
     */
    public function testExecuteInverseWithoutPreImageThrows(): void
    {
        $intent = new Intent();
        $intent->addAction(new AddField('mig_articles', 'name', 'string'));

        $fake = new FakeAdapter();

        $this->expectException(IrreversibleMigrationException::class);
        (new Plan($intent))->executeInverse($fake);
    }

    /**
     * Test executeInverse() throws for an explicit validator without pre-image.
     *
     * @return void
     */
    public function testExecuteInverseExplicitValidatorWithoutPreImageThrows(): void
    {
        $intent = new Intent();
        $intent->addAction(new SetValidator('mig_articles', ['$jsonSchema' => ['bsonType' => 'object']]));

        $fake = new FakeAdapter();

        $this->expectException(IrreversibleMigrationException::class);
        (new Plan($intent))->executeInverse($fake);
    }

    /**
     * Test executeInverse() throws for a drop without a captured key.
     *
     * @return void
     */
    public function testExecuteInverseDropWithoutKeyThrows(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropIndex('mig_articles', 'email_1'));

        $fake = new FakeAdapter();

        $this->expectException(IrreversibleMigrationException::class);
        (new Plan($intent))->executeInverse($fake);
    }

    /**
     * Test drops recreate the captured snapshot on inverse.
     *
     * @return void
     */
    public function testExecuteInverseDropRestoresSnapshot(): void
    {
        $snapshot = [
            'validator' => ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]],
            'indexes' => [
                'email_1' => ['key' => ['email' => 1], 'unique' => true],
            ],
        ];

        $intent = new Intent();
        $intent->addAction(new DropCollection('mig_articles', $snapshot));

        $fake = new FakeAdapter();
        (new Plan($intent))->executeInverse($fake);

        $this->assertArrayHasKey('mig_articles', $fake->collections);
        $this->assertSame($snapshot['validator'], $fake->collections['mig_articles']['validator']);
        $this->assertSame(
            ['key' => ['email' => 1], 'unique' => true, 'name' => 'email_1'],
            $fake->collections['mig_articles']['indexes']['email_1'],
        );
    }

    /**
     * Test a create with an explicit validator option uses it verbatim.
     *
     * @return void
     */
    public function testCreateWithExplicitValidatorOption(): void
    {
        $validator = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];

        $intent = new Intent();
        $intent->addAction(new CreateCollection('mig_articles', ['validator' => $validator]));
        $intent->addAction(new AddField('mig_articles', 'name', 'string'));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $this->assertSame($validator, $fake->collections['mig_articles']['validator']);
    }

    /**
     * Test inverse of a bare drop recreates an empty collection.
     *
     * Without a captured snapshot there is nothing to restore; the
     * collection comes back empty rather than throwing.
     *
     * @return void
     */
    public function testExecuteInverseBareDropRecreatesEmpty(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropCollection('mig_articles'));

        $fake = new FakeAdapter();
        (new Plan($intent))->executeInverse($fake);

        $this->assertArrayHasKey('mig_articles', $fake->collections);
        $this->assertNull($fake->collections['mig_articles']['validator']);
    }

    /**
     * Test executeInverse drops collections created by the forward plan.
     *
     * @return void
     */
    public function testExecuteInverseDropsCreates(): void
    {
        $intent = new Intent();
        $intent->addAction(new CreateCollection('mig_articles', []));
        $intent->addAction(new AddIndex('mig_articles', 'email_1', ['email' => 1]));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);
        $this->assertArrayHasKey('mig_articles', $fake->collections);

        (new Plan($intent))->executeInverse($fake);

        $this->assertArrayNotHasKey('mig_articles', $fake->collections);
    }

    /**
     * Test create and drop views execute between alters and drops.
     *
     * @return void
     */
    public function testViewsExecuteAfterAlters(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropCollection('mig_old'));
        $intent->addAction(new CreateView(new ViewDefinition(
            'mig_published',
            'mig_articles',
            [['$match' => ['published' => true]]],
        )));

        $fake = new FakeAdapter();
        (new Plan($intent))->execute($fake);

        $methods = array_column($fake->calls, 0);
        $this->assertContains('createView', $methods);
        $this->assertArrayHasKey('mig_published', $fake->collections);
        $this->assertLessThan(
            array_search('dropCollection', $methods, true),
            array_search('createView', $methods, true),
        );
    }

    /**
     * Test a created view drops on inverse.
     *
     * @return void
     */
    public function testExecuteInverseDropsCreatedView(): void
    {
        $intent = new Intent();
        $intent->addAction(new CreateView(new ViewDefinition(
            'mig_published',
            'mig_articles',
            [['$match' => ['published' => true]]],
        )));

        $fake = new FakeAdapter();
        $fake->createView('mig_published', 'mig_articles', [['$match' => ['published' => true]]]);
        (new Plan($intent))->executeInverse($fake);

        $this->assertArrayNotHasKey('mig_published', $fake->collections);
    }

    /**
     * Test dropping a view restores the captured definition on inverse.
     *
     * @return void
     */
    public function testExecuteInverseDropViewRestoresDefinition(): void
    {
        $pipeline = [['$match' => ['published' => true]]];
        $intent = new Intent();
        $intent->addAction(new DropView(
            'mig_published',
            new ViewDefinition('mig_published', 'mig_articles', $pipeline),
        ));

        $fake = new FakeAdapter();
        (new Plan($intent))->executeInverse($fake);

        $this->assertArrayHasKey('mig_published', $fake->collections);
        $this->assertSame('mig_articles', $fake->collections['mig_published']['viewOn']);
        $this->assertSame($pipeline, $fake->collections['mig_published']['pipeline']);
    }

    /**
     * Test executeInverse() throws for a view drop without a definition.
     *
     * @return void
     */
    public function testExecuteInverseDropViewWithoutDefinitionThrows(): void
    {
        $intent = new Intent();
        $intent->addAction(new DropView('mig_published'));

        $fake = new FakeAdapter();

        $this->expectException(IrreversibleMigrationException::class);
        (new Plan($intent))->executeInverse($fake);
    }
}
