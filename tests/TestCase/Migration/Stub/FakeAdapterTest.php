<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Stub;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Db\Adapter\AdapterInterface;

/**
 * Tests the in-memory FakeAdapter read and journal helpers.
 *
 * The fake mirrors `AdapterInterface` reads so plan purity and snapshot
 * capture can be tested without a database. No `#[CoversClass]` here:
 * a test double is not a valid coverage target (same rule as F2 for traits).
 */
class FakeAdapterTest extends TestCase
{
    /**
     * Test validator and index reads against in-memory collections.
     *
     * @return void
     */
    public function testReads(): void
    {
        $fake = new FakeAdapter();

        $this->assertNull($fake->getValidator('mig_articles'));
        $this->assertFalse($fake->hasValidator('mig_articles'));
        $this->assertSame([], $fake->getIndexes('mig_articles'));
        $this->assertFalse($fake->hasIndex('mig_articles', 'email_1'));

        $fake->createCollection('mig_articles');
        $fake->setValidator('mig_articles', ['$jsonSchema' => ['bsonType' => 'object']]);
        $fake->createIndex('mig_articles', ['email' => 1], ['unique' => true]);

        $this->assertTrue($fake->hasValidator('mig_articles'));
        $this->assertSame(
            ['$jsonSchema' => ['bsonType' => 'object']],
            $fake->getValidator('mig_articles'),
        );
        $this->assertTrue($fake->hasIndex('mig_articles', 'email_1'));
        $this->assertArrayHasKey('email_1', $fake->getIndexes('mig_articles'));
        $this->assertSame(AdapterInterface::MIGRATION_COLLECTION, $fake->getSchemaTableName());
    }

    /**
     * Test cleanupMissing purges only the listed versions.
     *
     * @return void
     */
    public function testCleanupMissing(): void
    {
        $fake = new FakeAdapter();
        $fake->versions = [20260811000000, 20260811000001];
        $fake->versionLog = [
            20260811000000 => ['version' => 20260811000000],
            20260811000001 => ['version' => 20260811000001],
        ];

        $this->assertSame(0, $fake->cleanupMissing([]));
        $this->assertSame(1, $fake->cleanupMissing([20260811000001]));
        $this->assertSame([20260811000000], $fake->versions);
        $this->assertArrayNotHasKey(20260811000001, $fake->versionLog);
    }

    /**
     * Test createView and dropView round-trip in memory.
     *
     * @return void
     */
    public function testCreateAndDropView(): void
    {
        $fake = new FakeAdapter();
        $fake->createView('mig_published', 'mig_articles', []);

        $this->assertArrayHasKey('mig_published', $fake->collections);

        $fake->dropView('mig_published');

        $this->assertArrayNotHasKey('mig_published', $fake->collections);
    }
}
