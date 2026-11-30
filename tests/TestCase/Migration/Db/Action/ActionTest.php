<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Action;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\CreateCollection;
use Crustum\Mongo\Migration\Db\Action\DropCollection;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameCollection;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Plan\Intent;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\Action value objects and Db\Plan\Intent.
 */
#[CoversClass(AddField::class)]
#[CoversClass(AddIndex::class)]
#[CoversClass(CreateCollection::class)]
#[CoversClass(DropCollection::class)]
#[CoversClass(DropIndex::class)]
#[CoversClass(RemoveField::class)]
#[CoversClass(RenameCollection::class)]
#[CoversClass(SetValidator::class)]
#[CoversClass(Intent::class)]
class ActionTest extends TestCase
{
    /**
     * Test AddField accessors.
     *
     * @return void
     */
    public function testAddField(): void
    {
        $action = new AddField('articles', 'title', 'string', ['required' => true]);

        $this->assertSame('addField', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('title', $action->getFieldName());
        $this->assertSame('string', $action->getType());
        $this->assertSame(['required' => true], $action->getOptions());
    }

    /**
     * Test AddField defaults to no options.
     *
     * @return void
     */
    public function testAddFieldDefaultOptions(): void
    {
        $action = new AddField('articles', 'title', 'string');

        $this->assertSame([], $action->getOptions());
    }

    /**
     * Test AddIndex accessors.
     *
     * @return void
     */
    public function testAddIndex(): void
    {
        $action = new AddIndex('articles', 'author_id_1', ['author_id' => 1], ['unique' => true]);

        $this->assertSame('addIndex', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('author_id_1', $action->getIndexName());
        $this->assertSame(['author_id' => 1], $action->getKey());
        $this->assertSame(['unique' => true], $action->getOptions());
    }

    /**
     * Test CreateCollection accessors.
     *
     * @return void
     */
    public function testCreateCollection(): void
    {
        $action = new CreateCollection('articles', ['capped' => true]);

        $this->assertSame('createCollection', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame(['capped' => true], $action->getOptions());
    }

    /**
     * Test DropCollection accessors.
     *
     * @return void
     */
    public function testDropCollection(): void
    {
        $action = new DropCollection('articles');

        $this->assertSame('dropCollection', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
    }

    /**
     * Test DropIndex accessors.
     *
     * @return void
     */
    public function testDropIndex(): void
    {
        $action = new DropIndex('articles', 'author_id_1');

        $this->assertSame('dropIndex', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('author_id_1', $action->getIndexName());
    }

    /**
     * Test RemoveField accessors.
     *
     * @return void
     */
    public function testRemoveField(): void
    {
        $action = new RemoveField('articles', 'title');

        $this->assertSame('removeField', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame('title', $action->getFieldName());
    }

    /**
     * Test RenameCollection accessors.
     *
     * @return void
     */
    public function testRenameCollection(): void
    {
        $action = new RenameCollection('articles', 'posts', true);

        $this->assertSame('renameCollection', $action->getName());
        $this->assertSame('articles', $action->getFrom());
        $this->assertSame('posts', $action->getTo());
        $this->assertTrue($action->getDropTarget());
    }

    /**
     * Test RenameCollection defaults to keeping the target.
     *
     * @return void
     */
    public function testRenameCollectionDefaultDropTarget(): void
    {
        $action = new RenameCollection('articles', 'posts');

        $this->assertFalse($action->getDropTarget());
    }

    /**
     * Test SetValidator accessors.
     *
     * @return void
     */
    public function testSetValidator(): void
    {
        $validator = ['$jsonSchema' => ['bsonType' => 'object']];
        $action = new SetValidator('articles', $validator);

        $this->assertSame('setValidator', $action->getName());
        $this->assertSame('articles', $action->getCollectionName());
        $this->assertSame($validator, $action->getValidator());
    }

    /**
     * Test SetValidator accepts a null validator (removal).
     *
     * @return void
     */
    public function testSetValidatorNull(): void
    {
        $action = new SetValidator('articles', null);

        $this->assertNull($action->getValidator());
    }

    /**
     * Test Intent collects actions and merges another intent.
     *
     * @return void
     */
    public function testIntent(): void
    {
        $intent = new Intent();
        $this->assertSame([], $intent->getActions());

        $add = new AddField('articles', 'title', 'string');
        $this->assertSame($intent, $intent->addAction($add));
        $this->assertSame([$add], $intent->getActions());

        $other = new Intent();
        $drop = new DropCollection('comments');
        $other->addAction($drop);

        $intent->merge($other);
        $this->assertSame([$add, $drop], $intent->getActions());
        $this->assertSame([$drop], $other->getActions());
    }
}
