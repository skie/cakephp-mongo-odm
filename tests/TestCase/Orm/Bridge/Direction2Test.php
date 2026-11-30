<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Orm\Bridge;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\Orm\Bridge\Orm\BelongsToOrm;
use Crustum\Mongo\Orm\Bridge\Orm\HasManyOrm;
use Crustum\Mongo\Orm\Bridge\Orm\HasOneOrm;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use InvalidArgumentException;
use TestApp\Model\Collection\FilesCollection;
use TestApp\Model\Table\FilesTable;

/**
 * Tests the P7 Direction-2 bridge associations (ODM Collection → ORM Table).
 *
 * The Mongo `Files` collection documents carry an `_id`; the SQL `files`
 * table rows reference it via `file_ref`. `belongsToOrm` loads one SQL row,
 * `hasManyOrm` loads all matching rows.
 */
class Direction2Test extends TestCase
{
    /**
     * SQL + Mongo fixtures.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Orm/Files',
    ];

    /**
     * The Direction-2 source collection.
     *
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected BaseCollection $Files;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->Files = $this->getCollectionLocator()->get('Files', [
            'className' => FilesCollection::class,
        ]);
        $this->assertInstanceOf(FilesCollection::class, $this->Files);

        $this->Files->deleteAll([]);
        $this->Files->saveOrFail($this->Files->newDocument(['_id' => '000000000000000000000001', 'path' => '/a']));
        $this->Files->saveOrFail($this->Files->newDocument(['_id' => '000000000000000000000002', 'path' => '/b']));
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->Files);

        parent::tearDown();
    }

    /**
     * Tests that belongsToOrm loads the single matching SQL row.
     *
     * @return void
     */
    public function testBelongsToOrmLoadsSingleRow(): void
    {
        $association = new BelongsToOrm('FileRow', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'fileRow',
            'className' => FilesTable::class,
        ]);

        $document = $this->Files->find()->where(['_id' => '000000000000000000000001'])->first();
        $association->load([$document]);

        $this->assertNotNull($document->get('fileRow'));
        $this->assertSame('report.pdf', $document->get('fileRow')->get('name'));
    }

    /**
     * Tests that hasManyOrm loads all matching SQL rows.
     *
     * @return void
     */
    public function testHasManyOrmLoadsRows(): void
    {
        $association = new HasManyOrm('FileRows', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'fileRows',
            'className' => FilesTable::class,
        ]);

        $document = $this->Files->find()->where(['_id' => '000000000000000000000001'])->first();
        $association->load([$document]);

        $this->assertCount(1, $document->get('fileRows'));
        $this->assertSame('report.pdf', $document->get('fileRows')[0]->get('name'));
    }

    /**
     * Tests that the registered sugar resolves via getOrmAssociation().
     *
     * @return void
     */
    public function testRegisteredSugarAssociations(): void
    {
        $this->assertInstanceOf(BelongsToOrm::class, $this->Files->getOrmAssociation('FileRow'));
        $this->assertInstanceOf(HasManyOrm::class, $this->Files->getOrmAssociation('FileRows'));
        $this->assertNull($this->Files->getOrmAssociation('Missing'));
    }

    /**
     * Tests that hasOneOrm loads the single matching SQL row.
     *
     * @return void
     */
    public function testHasOneOrmLoadsSingleRow(): void
    {
        $association = new HasOneOrm('FileRow', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'fileRow',
            'className' => FilesTable::class,
        ]);

        $document = $this->Files->find()->where(['_id' => '000000000000000000000001'])->first();
        $association->load([$document]);

        $this->assertNotNull($document->get('fileRow'));
        $this->assertSame('report.pdf', $document->get('fileRow')->get('name'));
    }

    /**
     * Tests that hasOneOrm attaches null when nothing matches.
     *
     * @return void
     */
    public function testHasOneOrmNoMatchAttachesNull(): void
    {
        $association = new HasOneOrm('FileRow', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'fileRow',
            'className' => FilesTable::class,
        ]);

        $document = $this->Files->find()->where(['_id' => '000000000000000000000002'])->first();
        $association->load([$document]);

        $this->assertNull($document->get('fileRow'));
    }

    /**
     * Tests the Direction-2 association defaults.
     *
     * @return void
     */
    public function testOrmAssociationDefaults(): void
    {
        $hasOne = new HasOneOrm('FileRow', $this->Files, ['className' => FilesTable::class]);

        $this->assertSame('FileRow', $hasOne->getName());
        $this->assertSame($this->Files, $hasOne->getSource());
        $this->assertSame('file_row', $hasOne->getProperty());
        $this->assertSame('file_id', $hasOne->getForeignKey());
        $this->assertSame('id', $hasOne->getBindingKey());
        $this->assertSame([], $hasOne->getConditions());

        $belongsTo = new BelongsToOrm('FileRow', $this->Files, ['className' => FilesTable::class]);

        $this->assertSame('file_row_id', $belongsTo->getForeignKey());
        $this->assertSame('_id', $belongsTo->getBindingKey());
        $this->assertSame('file_row', $belongsTo->getProperty());

        $hasMany = new HasManyOrm('FileRows', $this->Files, ['className' => FilesTable::class]);

        $this->assertSame([], $hasMany->getConditions());
    }

    /**
     * Tests loadByKeys() honors target conditions.
     *
     * @return void
     */
    public function testLoadByKeysWithConditions(): void
    {
        foreach (['BelongsToOrm', 'HasOneOrm', 'HasManyOrm'] as $class) {
            $fqcn = 'Crustum\\Mongo\\Orm\\Bridge\\Orm\\' . $class;
            $association = new $fqcn('FileRow', $this->Files, [
                'foreignKey' => 'file_ref',
                'property' => 'fileRow',
                'className' => FilesTable::class,
                'conditions' => ['name !=' => 'report.pdf'],
            ]);

            $this->assertSame([], $association->loadByKeys(['000000000000000000000001']));
        }
    }

    /**
     * Tests that find() pre-applies the association conditions.
     *
     * @return void
     */
    public function testFindAppliesConditions(): void
    {
        $association = new HasManyOrm('FileRows', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'fileRows',
            'className' => FilesTable::class,
            'conditions' => ['name' => 'report.pdf'],
        ]);

        $query = $association->find();
        $this->assertCount(1, $query->all()->toList());
    }

    /**
     * Tests the hasOneOrm sugar and loading all registered associations.
     *
     * @return void
     */
    public function testHasOneOrmSugarAndLoadAll(): void
    {
        $association = $this->Files->hasOneOrm('FileRowOne', [
            'foreignKey' => 'file_ref',
            'property' => 'fileRowOne',
            'className' => FilesTable::class,
        ]);

        $this->assertInstanceOf(HasOneOrm::class, $association);
        $this->assertSame($association, $this->Files->getOrmAssociation('FileRowOne'));

        $document = $this->Files->find()->where(['_id' => '000000000000000000000001'])->first();
        $this->Files->loadOrmAssociations([$document]);

        $this->assertNotNull($document->get('fileRow'));
        $this->assertCount(1, $document->get('fileRows'));
        $this->assertNotNull($document->get('fileRowOne'));
    }

    /**
     * Tests that getTarget() requires an ORM-aware source collection.
     *
     * @return void
     */
    public function testGetTargetRequiresOrmAwareSource(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must implement `Crustum\\Mongo\\Orm\\Bridge\\OrmTableAwareInterface`');

        new HasOneOrm('FileRow', new BaseCollection(['alias' => 'Ghost']), [
            'className' => FilesTable::class,
        ]);
    }

    /**
     * Tests that find() on a Direction-2 association is lazy.
     *
     * @return void
     */
    public function testFindReturnsLazyQuery(): void
    {
        $association = new HasOneOrm('FileRow', $this->Files, [
            'foreignKey' => 'file_ref',
            'property' => 'row',
            'className' => FilesTable::class,
        ]);

        $query = $association->find();
        $this->assertCount(1, $query->all());
    }
}
