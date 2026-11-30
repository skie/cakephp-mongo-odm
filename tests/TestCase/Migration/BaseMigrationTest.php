<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\BaseMigration;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the BaseMigration collection tracking and post-flight check.
 */
#[CoversClass(BaseMigration::class)]
class BaseMigrationTest extends TestCase
{
    /**
     * Test postFlightCheck passes when builders were flushed.
     *
     * @return void
     */
    public function testPostFlightCheckPassesWhenFlushed(): void
    {
        $migration = new class extends BaseMigration {
        };
        $migration->setAdapter(new FakeAdapter());
        $migration->collection('mig_articles')->addField('name', 'string')->create();

        $migration->postFlightCheck();
        $this->addToAssertionCount(1);
    }

    /**
     * Test postFlightCheck throws for builders with pending actions.
     *
     * @return void
     */
    public function testPostFlightCheckThrowsWhenPending(): void
    {
        $migration = new class extends BaseMigration {
        };
        $migration->setAdapter(new FakeAdapter());
        $migration->collection('mig_articles')->addField('name', 'string');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Did you forget to call create() or update()?');
        $migration->postFlightCheck();
    }

    /**
     * Test createView and dropView delegate to the adapter.
     *
     * @return void
     */
    public function testCreateAndDropViewDelegate(): void
    {
        $migration = new class extends BaseMigration {
        };
        $fake = new FakeAdapter();
        $migration->setAdapter($fake);

        $migration->createView('mig_published', 'mig_articles', []);
        $migration->dropView('mig_published');

        $methods = array_column($fake->calls, 0);
        $this->assertContains('createView', $methods);
        $this->assertContains('dropView', $methods);
    }
}
