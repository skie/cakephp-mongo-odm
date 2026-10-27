<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Explorator;

use Cake\ORM\Entity;
use Cake\ORM\Locator\TableLocator;
use Crustum\Explorator\Builder;
use Crustum\Explorator\Engine\Engine;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Explorator\AtlasSearchEngine;
use Crustum\Mongo\Test\TestCase\ODM\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use TestApp\Model\Table\ExploratorSameNamespacesTable;
use TestApp\Model\Table\ExploratorUsersTable;
use Throwable;

/**
 * Live Atlas Search round-trip for the Explorator engine.
 *
 * Atlas-gated: skipped without `ATLAS_URL` (same variable as
 * `tools/atlas-smoke.php`; direct `new Connection`, never
 * `ConnectionManager`, as Cake's DSN parser rejects Atlas URLs). Uses a
 * single shared collection/index (free clusters allow only 3 search
 * indexes) and drops it afterwards.
 *
 * Mirrors the laravel-mongodb Scout reference
 * (`laravel-mongodb/tests/Scout/ScoutIntegrationTest.php`): all probe
 * documents are seeded once in `setUpBeforeClass`, a readiness gate waits
 * until the engine itself sees every document, and the tests assert
 * immediately — only delete propagation still polls, as deletes reindex
 * asynchronously too. No raw `$search`/`$count` stages anywhere: every
 * observation goes through the engine API.
 *
 * Fixtures live in `tests/test_app/TestApp/Model/{Table,Entity}/Explorator*`
 * (same setup as `laravel-mongodb/tests/Scout/Models/`); SQL rows live in
 * the `explorator_*` schema tables, the search index in `explorator_probes`.
 */
#[CoversClass(AtlasSearchEngine::class)]
#[Group('atlas')]
#[Group('external-network')]
class AtlasSearchEngineIntegrationTest extends TestCase
{
    /**
     * Probe database (separate from the smoke script's).
     *
     * @var string
     */
    protected static string $database = 'atlas_explorator';

    /**
     * Single shared probe collection (one `explorator` index).
     *
     * @var string
     */
    protected static string $collection = 'explorator_probes';

    /**
     * @var \Crustum\Mongo\Database\Connection|null
     */
    protected static ?Connection $connection = null;

    /**
     * @var \Crustum\Mongo\Explorator\AtlasSearchEngine|null
     */
    protected static ?AtlasSearchEngine $engine = null;

    /**
     * @var \TestApp\Model\Table\ExploratorUsersTable|null
     */
    protected static ?ExploratorUsersTable $users = null;

    /**
     * Seeded SQL row ids, keyed by probe label.
     *
     * @var array<string, int>
     */
    protected static array $ids = [];

    /**
     * Seed the probe index once per class and gate on readiness.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (!class_exists(Engine::class)) {
            self::markTestSkipped('crustum/explorator not installed');
        }

        $url = getenv('ATLAS_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('Set ATLAS_URL to run the Atlas Search integration tests.');
        }

        try {
            /** @var \Crustum\Mongo\Database\Connection $connection */
            $connection = new Connection([
                'driver' => MongoDriver::class,
                'url' => $url,
                'database' => self::$database,
            ]);
            $engine = new AtlasSearchEngine($connection);

            $users = new ExploratorUsersTable(['alias' => 'ExploratorUsers']);
            $sameNamespaces = new ExploratorSameNamespacesTable(['alias' => 'ExploratorSameNamespaces']);
            $locator = new TableLocator();
            $locator->set('ExploratorUsers', $users);
            $locator->set('ExploratorSameNamespaces', $sameNamespaces);
            $engine->setTableLocator($locator);

            // Drop leftovers from aborted runs first (like laravel-mongodb
            // does): recreating an existing index name throws.
            try {
                $connection->getDatabase()->dropCollection(self::$collection);
            } catch (Throwable) {
            }

            // Dynamic mappings index strings analyzed, which `equals`/`in`
            // never match; the facet field needs an explicit `token`
            // mapping. Same pattern as laravel-mongodb's `bool_field`.
            $engine->createIndex(self::$collection, [
                'wait' => true,
                'definition' => [
                    'mappings' => [
                        'dynamic' => true,
                        'fields' => ['color' => ['type' => 'token']],
                    ],
                ],
            ]);
        } catch (Throwable $throwable) {
            self::markTestSkipped('Atlas Search is not reachable: ' . $throwable->getMessage());
        }

        assert(isset($connection, $engine, $users));

        self::$connection = $connection;
        self::$engine = $engine;
        self::$users = $users;

        // Every title carries the `probe` token so the readiness gate sees
        // all documents through one engine search.
        $seeds = [
            'atlas-1' => ['title' => 'hello atlas probe world', 'color' => 'red'],
            'atlas-2' => ['title' => 'hello atlas probe search', 'color' => 'red'],
            'red' => ['title' => 'filter me probe', 'color' => 'red'],
            'blue' => ['title' => 'filter me probe', 'color' => 'blue'],
            'map' => ['title' => 'hydration probe', 'color' => 'red'],
            'gone' => ['title' => 'temporary probe document', 'color' => 'red'],
        ];

        // Start from a clean index: aborted runs may leave documents behind.
        $engine->flush($users);

        $entities = [];
        foreach ($seeds as $label => $data) {
            $entity = $users->newEntity($data);
            if ($users->save($entity) === false) {
                self::fail('Could not seed the explorator_users row for "' . $label . '".');
            }

            self::$ids[$label] = (int)$entity->get('id');
            $entities[] = $entity;
        }

        try {
            $engine->update($entities);
        } catch (Throwable $throwable) {
            self::markTestSkipped('Atlas Search is not reachable: ' . $throwable->getMessage());
        }

        self::waitForGate(count($entities));
    }

    /**
     * Drop the probe collection and the seeded SQL rows once per class.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        if (self::$users instanceof ExploratorUsersTable) {
            try {
                self::$users->deleteAll([]);
            } catch (Throwable) {
            }
        }

        if (self::$connection instanceof Connection) {
            try {
                self::$connection->getDatabase()->dropCollection(self::$collection);
            } catch (Throwable) {
            }
        }

        self::$connection = null;
        self::$engine = null;
        self::$users = null;
        self::$ids = [];

        parent::tearDownAfterClass();
    }

    /**
     * Wait until the engine itself returns every seeded document.
     *
     * Index READY alone does not mean documents are searchable yet; this
     * gate is what lets the tests below assert immediately.
     *
     * @param int $expected Expected document count
     * @param int $timeout Timeout in seconds
     * @return void
     */
    protected static function waitForGate(int $expected, int $timeout = 180): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $expectedIds = array_values(self::$ids);
        sort($expectedIds);

        $deadline = time() + $timeout;
        do {
            try {
                $results = self::$engine->search(new Builder(self::$users, 'probe'));
                $ids = array_column($results['results'], '_id');
                $ids = array_map(intval(...), $ids);
                sort($ids);
                if ($ids === $expectedIds) {
                    return;
                }
            } catch (Throwable) {
            }

            sleep(5);
        } while (time() < $deadline);

        self::fail('Atlas Search did not index ' . $expected . ' documents within ' . $timeout . ' seconds.');
    }

    /**
     * Poll a probe until it passes or the timeout elapses.
     *
     * Only delete propagation still needs polling; everything else is
     * covered by the class-level readiness gate.
     *
     * @param callable(): bool $probe Probe
     * @param int $timeout Timeout in seconds
     * @return void
     */
    protected function waitForSearch(callable $probe, int $timeout = 90): void
    {
        $deadline = time() + $timeout;
        do {
            try {
                if ($probe()) {
                    return;
                }
            } catch (Throwable) {
            }

            sleep(2);
        } while (time() < $deadline);

        $this->fail('Atlas Search did not converge within ' . $timeout . ' seconds.');
    }

    /**
     * Basic search finds the indexed SQL rows.
     *
     * @return void
     */
    public function testBasicSearch(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $results = self::$engine->search(new Builder(self::$users, 'atlas'));

        $ids = array_map(intval(...), array_column($results['results'], '_id'));
        sort($ids);
        $this->assertSame([self::$ids['atlas-1'], self::$ids['atlas-2']], $ids);
    }

    /**
     * Where filters narrow Atlas results.
     *
     * @return void
     */
    public function testWhereFilter(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $results = self::$engine->search(
            (new Builder(self::$users, 'filter'))->where('color', 'red'),
        );

        $ids = array_map(intval(...), array_column($results['results'], '_id'));
        $this->assertContains(self::$ids['red'], $ids);
        $this->assertNotContains(self::$ids['blue'], $ids);
    }

    /**
     * WhereIn filters narrow Atlas results.
     *
     * @return void
     */
    public function testWhereInFilter(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $results = self::$engine->search(
            (new Builder(self::$users, 'filter'))->whereIn('color', ['blue']),
        );

        $ids = array_map(intval(...), array_column($results['results'], '_id'));
        $this->assertSame([self::$ids['blue']], $ids);
    }

    /**
     * Paginated search pages through the probe documents.
     *
     * @return void
     */
    public function testPaginatedSearch(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $page1 = self::$engine->paginate(new Builder(self::$users, 'probe'), 5, 1);
        $page2 = self::$engine->paginate(new Builder(self::$users, 'probe'), 5, 2);

        $this->assertSame(6, $page1['total']);
        $this->assertCount(5, $page1['results']);
        $this->assertCount(1, $page2['results']);
    }

    /**
     * Mapped ids list the hit keys.
     *
     * @return void
     */
    public function testMapIdsKeys(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $results = self::$engine->search(new Builder(self::$users, 'atlas'));
        $keys = self::$engine->mapIds($results)->toList();

        $keys = array_map(intval(...), $keys);
        sort($keys);
        $this->assertSame([self::$ids['atlas-1'], self::$ids['atlas-2']], $keys);
    }

    /**
     * Mapped entities hydrate from SQL in search order with metadata.
     *
     * @return void
     */
    public function testMapHydrates(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $mapped = self::$engine->get(new Builder(self::$users, 'hydration'));

        $this->assertSame(1, $mapped->count());
        $first = $mapped->first();
        $this->assertSame(self::$ids['map'], (int)$first->get('id'));
        $this->assertSame('hydration probe', $first->get('title'));
    }

    /**
     * Sorting by relevance score orders the hits.
     *
     * @return void
     */
    public function testSortByRelevanceScore(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        $results = self::$engine->search(
            (new Builder(self::$users, 'atlas'))->orderBy('_score', 'desc'),
        );

        $ids = array_map(intval(...), array_column($results['results'], '_id'));
        sort($ids);
        $this->assertSame([self::$ids['atlas-1'], self::$ids['atlas-2']], $ids);
    }

    /**
     * Delete removes documents from the index.
     *
     * @return void
     */
    public function testDeleteRemoves(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

        /** @var \TestApp\Model\Entity\ExploratorUser $entity */
        $entity = self::$users->get(self::$ids['gone']);

        $results = self::$engine->search(new Builder(self::$users, 'temporary'));
        $this->assertGreaterThan(0, $results['total']);

        self::$engine->delete([$entity]);

        $this->waitForSearch(function (): bool {
            assert(self::$engine instanceof AtlasSearchEngine && self::$users instanceof ExploratorUsersTable);

            return self::$engine->search(new Builder(self::$users, 'temporary'))['total'] === 0;
        });
    }

    /**
     * Indexing into the model's own collection is rejected.
     *
     * Uses the real `ExploratorSameNamespacesTable` fixture; the guard
     * throws before any Atlas I/O happens.
     *
     * @return void
     */
    public function testCannotIndexInSameNamespace(): void
    {
        assert(self::$engine instanceof AtlasSearchEngine);

        $entity = new Entity(['id' => 1, 'name' => 'test']);
        $entity->setSource('ExploratorSameNamespaces');

        $this->expectException(LogicException::class);
        self::$engine->update([$entity]);
    }
}
