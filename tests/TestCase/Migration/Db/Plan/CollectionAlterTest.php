<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Db\Plan;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\Action\AddField;
use Crustum\Mongo\Migration\Db\Action\AddIndex;
use Crustum\Mongo\Migration\Db\Action\ChangeField;
use Crustum\Mongo\Migration\Db\Action\DropIndex;
use Crustum\Mongo\Migration\Db\Action\RemoveField;
use Crustum\Mongo\Migration\Db\Action\RenameField;
use Crustum\Mongo\Migration\Db\Action\SetValidator;
use Crustum\Mongo\Migration\Db\Plan\CollectionAlter;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the Db\Plan\CollectionAlter grouping node.
 */
#[CoversClass(CollectionAlter::class)]
#[CoversClass(AddField::class)]
#[CoversClass(ChangeField::class)]
#[CoversClass(AddIndex::class)]
#[CoversClass(DropIndex::class)]
#[CoversClass(RemoveField::class)]
#[CoversClass(RenameField::class)]
#[CoversClass(SetValidator::class)]
class CollectionAlterTest extends TestCase
{
    /**
     * Test accessors start empty.
     *
     * @return void
     */
    public function testStartsEmpty(): void
    {
        $alter = new CollectionAlter('articles');

        $this->assertSame('articles', $alter->getCollection());
        $this->assertSame([], $alter->getFields());
        $this->assertSame([], $alter->getFieldRemoves());
        $this->assertSame([], $alter->getFieldRenames());
        $this->assertNull($alter->getValidator());
        $this->assertSame([], $alter->getIndexCreates());
        $this->assertSame([], $alter->getIndexDrops());
        $this->assertFalse($alter->hasValidatorChanges());
    }

    /**
     * Test field declarations last-wins per name across add and change.
     *
     * @return void
     */
    public function testFieldsLastWins(): void
    {
        $alter = new CollectionAlter('articles');
        $alter->addField(new AddField('articles', 'title', 'string'));
        $alter->addField(new ChangeField('articles', 'title', 'text'));

        $fields = $alter->getFields();
        $this->assertArrayHasKey('title', $fields);
        $this->assertSame('text', $fields['title']->getType());
        $this->assertTrue($alter->hasValidatorChanges());
    }

    /**
     * Test removals, renames, and explicit validator tracking.
     *
     * @return void
     */
    public function testRemovesRenamesValidator(): void
    {
        $alter = new CollectionAlter('articles');
        $alter->addFieldRemove(new RemoveField('articles', 'old'));
        $alter->addFieldRename(new RenameField('articles', 'a', 'b'));

        $this->assertArrayHasKey('old', $alter->getFieldRemoves());
        $this->assertCount(1, $alter->getFieldRenames());
        $this->assertTrue($alter->hasValidatorChanges());

        $validator = ['$jsonSchema' => ['bsonType' => 'object']];
        $alter->setValidator(new SetValidator('articles', $validator));
        $this->assertSame($validator, $alter->getValidator()?->getValidator());
    }

    /**
     * Test index create/drop removal returns the action.
     *
     * @return void
     */
    public function testIndexCreateDropRemoval(): void
    {
        $alter = new CollectionAlter('articles');
        $alter->addIndexCreate(new AddIndex('articles', 'a_1', ['a' => 1]));
        $alter->addIndexDrop(new DropIndex('articles', 'b_1'));

        $this->assertArrayHasKey('a_1', $alter->getIndexCreates());
        $this->assertArrayHasKey('b_1', $alter->getIndexDrops());

        $removed = $alter->removeIndexCreate('a_1');
        $this->assertSame('a_1', $removed?->getIndexName());
        $this->assertNull($alter->removeIndexCreate('missing'));

        $removedDrop = $alter->removeIndexDrop('b_1');
        $this->assertSame('b_1', $removedDrop?->getIndexName());
        $this->assertNull($alter->removeIndexDrop('missing'));
    }
}
