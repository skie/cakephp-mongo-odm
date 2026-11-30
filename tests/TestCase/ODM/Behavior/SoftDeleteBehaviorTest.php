<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Behavior;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Behavior\SoftDeleteBehavior;
use Crustum\Mongo\ODM\Document;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the SoftDeleteBehavior.
 */
#[CoversClass(SoftDeleteBehavior::class)]
class SoftDeleteBehaviorTest extends TestCase
{
    /**
     * Mongo fixtures.
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'plugin.Crustum/Mongo.Articles',
    ];

    /**
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected BaseCollection $articles;

    /**
     * Whether the soft-delete event fired.
     *
     * @var bool
     */
    protected bool $softDeleteFired = false;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->articles = $this->getCollectionLocator()->get('Articles');
        $this->articles->addBehavior('SoftDelete');

        $this->softDeleteFired = false;
        $this->articles->getEventManager()->on(
            'Collection.afterSoftDelete',
            function (): void {
                $this->softDeleteFired = true;
            },
        );
    }

    /**
     * Test delete() timestamps the document instead of removing it.
     *
     * @return void
     */
    public function testDeleteSoftDeletes(): void
    {
        $document = $this->articles->get('000000000000000000000001');
        $this->assertTrue($this->articles->delete($document));

        $reloaded = $this->articles->find()->applyOptions(['withDeleted' => true])
            ->where(['_id' => '000000000000000000000001'])
            ->first();
        $this->assertInstanceOf(Document::class, $reloaded);
        $this->assertInstanceOf(DateTimeInterface::class, $reloaded->get('deleted_at'));
        $this->assertTrue($this->softDeleteFired);
    }

    /**
     * Test soft-deleted documents are excluded from default finds.
     *
     * @return void
     */
    public function testFindExcludesSoftDeleted(): void
    {
        $document = $this->articles->get('000000000000000000000001');
        $this->articles->delete($document);

        $this->assertCount(2, $this->articles->find()->toArray());
        $this->assertNull(
            $this->articles->find()->where(['_id' => '000000000000000000000001'])->first(),
        );
    }

    /**
     * Test the withDeleted option includes soft-deleted documents.
     *
     * @return void
     */
    public function testFindWithDeletedIncludesSoftDeleted(): void
    {
        $document = $this->articles->get('000000000000000000000001');
        $this->articles->delete($document);

        $result = $this->articles->find()->applyOptions(['withDeleted' => true])->toArray();
        $this->assertCount(3, $result);
    }

    /**
     * Test forceDelete removes the document for real.
     *
     * @return void
     */
    public function testForceDeleteRemoves(): void
    {
        $document = $this->articles->get('000000000000000000000001');
        $this->assertTrue($this->articles->delete($document, ['forceDelete' => true]));

        $this->assertCount(2, $this->articles->find()->applyOptions(['withDeleted' => true])->toArray());
        $this->assertFalse($this->softDeleteFired);
    }
}
