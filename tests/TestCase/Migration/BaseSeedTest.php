<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\BaseSeed;
use Crustum\Mongo\Migration\Config\Config;
use Crustum\Mongo\Migration\Migration\Manager;
use Crustum\Mongo\Test\TestCase\Migration\Stub\FakeAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

/**
 * Tests the BaseSeed helpers.
 */
#[CoversClass(BaseSeed::class)]
class BaseSeedTest extends TestCase
{
    /**
     * @var \Cake\Console\ConsoleIo
     */
    protected ConsoleIo $io;

    /**
     * @var \Cake\Console\TestSuite\StubConsoleOutput
     */
    protected StubConsoleOutput $out;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->out = new StubConsoleOutput();
        $this->out->setOutputAs(StubConsoleOutput::PLAIN);

        $this->io = new ConsoleIo($this->out, $this->out, new StubConsoleInput([]));
    }

    /**
     * Returns the joined plain output of the stub console.
     *
     * @return string
     */
    protected function getOutput(): string
    {
        $lines = $this->out->messages();
        $lines = array_map(strip_tags(...), $lines);

        return implode("\n", $lines);
    }

    /**
     * Finds a seed by name through the test-app seed set.
     *
     * @param string $name Seed name
     * @return \Crustum\Mongo\Migration\BaseSeed
     */
    protected function findSeed(string $name): BaseSeed
    {
        $manager = new Manager(new Config(ManagerTest::getConfigArray()), $this->io);
        foreach ($manager->getSeeds() as $seed) {
            if ($seed->getName() === $name) {
                return $seed;
            }
        }

        $this->fail(sprintf('Seed `%s` was not found', $name));
    }

    /**
     * Test anonymous seeds resolve to the file name, not the class string.
     *
     * The anonymous prefix must match the real namespace
     * (`Crustum\Mongo\Migration\BaseSeed@anonymous`); otherwise the log
     * fills with `class@anonymous` garbage and re-runs never match.
     *
     * @return void
     */
    public function testAnonymousGetName(): void
    {
        $seed = new class extends BaseSeed {
        };

        $this->assertStringNotContainsString('@anonymous', $seed->getName());
    }

    /**
     * Test insertOrUpdate rejects the legacy 4-arg SQL signature.
     *
     * The extra arguments would otherwise be silently mis-bound (`$updateColumns`
     * read as `$filter`), upserting on the wrong filter.
     *
     * @return void
     */
    public function testInsertOrUpdateRejectsLegacySignature(): void
    {
        $seed = new class extends BaseSeed {
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not supported on Mongo');

        $seed->insertOrUpdate('mig_seed_posts', ['body' => 'x'], [], ['body'], ['body']);
    }

    /**
     * Test call() runs another seeder with explicit options.
     *
     * @return void
     */
    public function testCallRunsDependentSeed(): void
    {
        $caller = $this->findSeed('UserSeeder');
        $caller->setAdapter(new FakeAdapter());
        $caller->setIo($this->io);

        $caller->call('GSeeder', ['connection' => 'test_mongo', 'source' => 'ManagerSeeds']);

        $this->assertStringContainsString('GSeeder', $this->getOutput());
        $this->assertStringContainsString('seeded', $this->getOutput());
    }

    /**
     * Test call() inherits connection, plugin, and source when unset.
     *
     * `pluginSplit()` routes `Plugin.Seed` names; the caller's config
     * supplies the defaults.
     *
     * @return void
     */
    public function testCallInheritsOptionsFromConfig(): void
    {
        $caller = $this->findSeed('UserSeeder');
        $caller->setAdapter(new FakeAdapter());
        $caller->setConfig(new Config(['source' => 'ManagerSeeds']));
        $caller->setIo($this->io);

        $caller->call('GSeeder', ['connection' => 'test_mongo']);

        $this->assertStringContainsString('GSeeder', $this->getOutput());
        $this->assertStringContainsString('seeded', $this->getOutput());
    }

    /**
     * Test insertOrSkip skips when the filter matches and inserts otherwise.
     *
     * @return void
     */
    public function testInsertOrSkip(): void
    {
        $connection = ConnectionManager::get('test_mongo');
        $seed = new class extends BaseSeed {
        };
        $seed->setAdapter(new FakeAdapter());

        try {
            $this->assertSame(0, $connection->getCollection('mig_seed_probe')->countDocuments());
            $seed->insertOrSkip('mig_seed_probe', ['a' => 1], ['a' => 1]);
            $this->assertSame(1, $connection->getCollection('mig_seed_probe')->countDocuments());

            $seed->insertOrSkip('mig_seed_probe', ['a' => 1], ['a' => 1]);
            $this->assertSame(1, $connection->getCollection('mig_seed_probe')->countDocuments());
        } finally {
            $connection->getDatabase()->dropCollection('mig_seed_probe');
        }
    }

    /**
     * Test hasCollection delegates to the adapter.
     *
     * @return void
     */
    public function testHasCollection(): void
    {
        $fake = new FakeAdapter();
        $seed = new class extends BaseSeed {
        };
        $seed->setAdapter($fake);

        $this->assertFalse($seed->hasCollection('mig_seed_probe'));

        $fake->createCollection('mig_seed_probe');

        $this->assertTrue($seed->hasCollection('mig_seed_probe'));
    }

    /**
     * Test insertOrUpdate upserts on the filter.
     *
     * @return void
     */
    public function testInsertOrUpdate(): void
    {
        $connection = ConnectionManager::get('test_mongo');
        $seed = new class extends BaseSeed {
        };
        $seed->setAdapter(new FakeAdapter());

        try {
            $seed->insertOrUpdate('mig_seed_probe', ['a' => 1], ['a' => 1]);
            $this->assertSame(1, $connection->getCollection('mig_seed_probe')->countDocuments());

            $seed->insertOrUpdate('mig_seed_probe', ['a' => 1, 'b' => 2], ['a' => 1]);
            $this->assertSame(1, $connection->getCollection('mig_seed_probe')->countDocuments());
            $doc = $connection->getCollection('mig_seed_probe')->findOne(['a' => 1]);
            $this->assertSame(2, $doc['b']);
        } finally {
            $connection->getDatabase()->dropCollection('mig_seed_probe');
        }
    }

    /**
     * Test getAdapter throws without an adapter.
     *
     * @return void
     */
    public function testGetAdapterThrows(): void
    {
        $seed = new class extends BaseSeed {
        };

        $this->expectException(RuntimeException::class);
        $seed->getAdapter();
    }

    /**
     * Test the base run() is a no-op.
     *
     * @return void
     */
    public function testBaseRunIsNoop(): void
    {
        $seed = new class extends BaseSeed {
        };
        $seed->run();

        $this->addToAssertionCount(1);
    }

    /**
     * Test call() requires IO.
     *
     * @return void
     */
    public function testCallWithoutIoThrows(): void
    {
        $seed = new class extends BaseSeed {
        };

        $this->expectException(RuntimeException::class);
        $seed->call('GSeeder', ['connection' => 'test_mongo']);
    }

    /**
     * Test runCall() requires IO.
     *
     * @return void
     */
    public function testRunCallWithoutIoThrows(): void
    {
        $seed = new class extends BaseSeed {
            /**
             * @param string $seeder Seed name
             * @param array<string, mixed> $options CLI options
             * @return void
             */
            public function exposedRunCall(string $seeder, array $options = []): void
            {
                $this->runCall($seeder, $options);
            }
        };
        $seed->setAdapter(new FakeAdapter());

        $this->expectException(RuntimeException::class);
        $seed->exposedRunCall('GSeeder', ['connection' => 'test_mongo']);
    }
}
