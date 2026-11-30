<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Action;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\CreateView;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\DropView;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\FieldDefinition;
use Crustum\Mongo\Migration\Db\IndexDefinition;
use Crustum\Mongo\Migration\Db\ViewDefinition;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the M1 action hardening: object payloads and reversibility matrix.
 *
 * Pure unit tests, no database.
 */
#[CoversClass(AddField::class)]
#[CoversClass(AddIndex::class)]
#[CoversClass(ChangeField::class)]
#[CoversClass(DropIndex::class)]
#[CoversClass(RemoveField::class)]
#[CoversClass(RenameCollection::class)]
#[CoversClass(CreateView::class)]
#[CoversClass(DropView::class)]
#[CoversClass(ViewDefinition::class)]
#[CoversClass(RenameField::class)]
#[CoversClass(SetValidator::class)]
class ActionMatrixTest extends TestCase
{
    /**
     * Test AddField::fromDefinition validates and carries type.
     *
     * @return void
     */
    public function testAddFieldFromDefinition(): void
    {
        $definition = FieldDefinition::fromOptions('title', 'string', ['null' => true]);
        $action = AddField::fromDefinition('articles', $definition);

        $this->assertSame('addField', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('title', $action->getFieldName());
        $this->assertSame('string', $action->getType());
        $this->assertTrue($action->getOptions()['null']);
    }

    /**
     * Test AddIndex::fromDefinition round-trips key and options.
     *
     * @return void
     */
    public function testAddIndexFromDefinition(): void
    {
        $definition = IndexDefinition::fromSpec('articles', ['email' => 1], ['unique' => true]);
        $action = AddIndex::fromDefinition($definition);

        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('email_1', $action->getIndexName());
        $this->assertSame(['email' => 1], $action->getKey());
        $this->assertSame(['unique' => true], $action->getOptions());
    }

    /**
     * Test DropIndex carries key and options for inversion.
     *
     * @return void
     */
    public function testDropIndexCarriesKeyAndOptions(): void
    {
        $action = new DropIndex('articles', 'email_1', ['email' => 1], ['unique' => true]);

        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame(['email' => 1], $action->getKey());
        $this->assertSame(['unique' => true], $action->getOptions());
    }

    /**
     * Test DropIndex stays backward compatible without key and options.
     *
     * @return void
     */
    public function testDropIndexDefaults(): void
    {
        $action = new DropIndex('articles', 'email_1');

        $this->assertNull($action->getKey());
        $this->assertSame([], $action->getOptions());
    }

    /**
     * Test SetValidator carries the pre-image for inversion.
     *
     * @return void
     */
    public function testSetValidatorPrevious(): void
    {
        $next = ['$jsonSchema' => ['bsonType' => 'object']];
        $previous = ['$jsonSchema' => ['bsonType' => 'object', 'properties' => []]];
        $action = new SetValidator('articles', $next, $previous, true);

        $this->assertSame($next, $action->getValidator());
        $this->assertSame($previous, $action->getPreviousValidator());
        $this->assertTrue($action->hasPreviousValidator());
    }

    /**
     * Test a captured null pre-image still counts as captured.
     *
     * A null previous means "no validator", which restores as a clear —
     * unlike an uncaptured pre-image, which is irreversible.
     *
     * @return void
     */
    public function testSetValidatorCapturedNullPrevious(): void
    {
        $action = new SetValidator('articles', ['$jsonSchema' => ['bsonType' => 'object']], null, true);

        $this->assertNull($action->getPreviousValidator());
        $this->assertTrue($action->hasPreviousValidator());
    }

    /**
     * Test SetValidator without pre-image reports none.
     *
     * @return void
     */
    public function testSetValidatorWithoutPrevious(): void
    {
        $action = new SetValidator('articles', null);

        $this->assertFalse($action->hasPreviousValidator());
    }

    /**
     * Test ChangeField accessors.
     *
     * @return void
     */
    public function testChangeField(): void
    {
        $action = new ChangeField('articles', 'age', 'integer', ['null' => true]);

        $this->assertSame('changeField', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('age', $action->getFieldName());
        $this->assertSame('integer', $action->getType());
        $this->assertSame(['null' => true], $action->getOptions());
        $this->assertNull($action->getPreviousType());
        $this->assertNull($action->getPreviousOptions());
    }

    /**
     * Test RenameField accessors.
     *
     * @return void
     */
    public function testRenameField(): void
    {
        $action = new RenameField('articles', 'name', 'full_name');

        $this->assertSame('renameField', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('name', $action->getFrom());
        $this->assertSame('full_name', $action->getTo());
    }

    /**
     * Test dual-name RenameCollection exposes no single target.
     *
     * @return void
     */
    public function testRenameCollectionHasNoSingleTarget(): void
    {
        $action = new RenameCollection('articles', 'posts');

        $this->assertNull($action->getCollectionName());
        $this->assertSame('articles', $action->getFrom());
        $this->assertSame('posts', $action->getTo());
    }

    /**
     * Test RemoveField carries the removed definition for inversion.
     *
     * @return void
     */
    public function testRemoveFieldCarriesRemovedDefinition(): void
    {
        $definition = FieldDefinition::fromOptions('title', 'string', []);
        $action = new RemoveField('articles', 'title', $definition);

        $this->assertSame($definition, $action->getRemovedDefinition());
    }

    /**
     * Test CreateView and DropView accessors.
     *
     * @return void
     */
    public function testCreateAndDropView(): void
    {
        $definition = new ViewDefinition('published', 'articles', [['$match' => ['published' => true]]]);

        $create = new CreateView($definition);
        $this->assertSame('createView', $create->getName());
        $this->assertSame('published', $create->getCollectionName());
        $this->assertSame($definition, $create->getView());

        $drop = new DropView('published');
        $this->assertSame('dropView', $drop->getName());
        $this->assertSame('published', $drop->getCollectionName());
        $this->assertSame('published', $drop->getViewName());
        $this->assertNull($drop->getView());

        $dropWithDefinition = new DropView('published', $definition);
        $this->assertSame($definition, $dropWithDefinition->getView());
    }

    /**
     * Test DropCollection carries a snapshot for inversion.
     *
     * @return void
     */
    public function testDropCollectionSnapshot(): void
    {
        $bare = new DropCollection('articles');
        $this->assertNull($bare->getSnapshot());
        $this->assertFalse($bare->hasSnapshot());

        $snapshot = ['validator' => ['a' => 1], 'indexes' => []];
        $withSnapshot = new DropCollection('articles', $snapshot);
        $this->assertSame($snapshot, $withSnapshot->getSnapshot());
        $this->assertTrue($withSnapshot->hasSnapshot());
    }

    /**
     * Test the reversibility matrix pairs every reversible action.
     *
     * Each row is [forward name, inverse name].
     *
     * @return void
     */
    public function testReversibilityMatrix(): void
    {
        $matrix = [
            ['createCollection', 'dropCollection'],
            ['dropCollection', 'createCollection'],
            ['renameCollection', 'renameCollection'],
            ['addField', 'removeField'],
            ['removeField', 'addField'],
            ['changeField', 'changeField'],
            ['renameField', 'renameField'],
            ['addIndex', 'dropIndex'],
            ['dropIndex', 'addIndex'],
            ['setValidator', 'setValidator'],
        ];

        $forward = [
            'createCollection' => (new CreateCollection('c'))->getName(),
            'dropCollection' => (new DropCollection('c'))->getName(),
            'renameCollection' => (new RenameCollection('a', 'b'))->getName(),
            'addField' => (new AddField('c', 'f', 'string'))->getName(),
            'removeField' => (new RemoveField('c', 'f'))->getName(),
            'changeField' => (new ChangeField('c', 'f', 'string'))->getName(),
            'renameField' => (new RenameField('c', 'a', 'b'))->getName(),
            'addIndex' => (new AddIndex('c', 'n', ['f' => 1]))->getName(),
            'dropIndex' => (new DropIndex('c', 'n'))->getName(),
            'setValidator' => (new SetValidator('c', null))->getName(),
        ];

        foreach ($matrix as [$from, $to]) {
            $this->assertArrayHasKey($from, $forward, "missing forward $from");
            $this->assertArrayHasKey($to, $forward, "missing inverse $to");
            $this->assertSame($from, $forward[$from]);
        }

        $this->assertCount(10, $matrix);
    }
}
