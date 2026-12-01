<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\TestSuite;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\RepositoryInterface;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TruncateStrategy;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Exception\MissingCollectionException;
use Crustum\Mongo\Test\Fixture\ArticlesFixture;
use Mockery;
use Mockery\LegacyMockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Model\Collection\ArticlesCollection;

/**
 * Tests the Mongo test-suite trait helpers.
 *
 * No `#[CoversClass]` here on purpose: targeting a trait yields an empty
 * coverage filter in this PHPUnit setup and the whole test would contribute
 * zero coverage (see working-memory note F2).
 */
class MongoTestTraitTest extends TestCase
{
    /**
     * @var string|null
     */
    private ?string $appNamespace = null;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->appNamespace = Configure::read('App.namespace');
        Configure::write('App.namespace', 'TestApp');
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        Configure::write('App.namespace', $this->appNamespace);
        Mockery::close();

        parent::tearDown();
    }

    /**
     * Test the default connection name.
     *
     * @return void
     */
    public function testDefaultMongoConnectionName(): void
    {
        $this->assertSame('test_mongo', TraitProbe::defaultMongoConnectionName());
    }

    /**
     * Test the connection and collection accessors.
     *
     * @return void
     */
    public function testGetMongoConnection(): void
    {
        $probe = new TraitProbe('probe');
        $connection = $probe->getMongoConnection();

        $this->assertInstanceOf(Connection::class, $connection);
        $this->assertSame(ConnectionManager::get('test_mongo'), $connection);
        $this->assertEquals(
            $connection->getCollection('sessions'),
            $probe->getCollection('sessions'),
        );
    }

    /**
     * Test mocking a collection keeps fixtures and associations working.
     *
     * @return void
     */
    public function testGetMockForCollection(): void
    {
        $probe = new TraitProbe('probe');
        $locator = $probe->getCollectionLocator();
        $had = $locator->exists('Articles') ? $locator->get('Articles') : null;

        try {
            $mock = $probe->getMockForCollection('Articles');

            $this->assertInstanceOf(BaseCollection::class, $mock);
            $this->assertInstanceOf(ArticlesCollection::class, $mock);
            $this->assertInstanceOf(LegacyMockInterface::class, $mock);
            $this->assertSame('Articles', $mock->getAlias());
            $this->assertSame($mock, $locator->get('Articles'));
        } finally {
            if ($had instanceof RepositoryInterface) {
                $locator->set('Articles', $had);
            } else {
                $locator->remove('Articles');
            }
        }
    }

    /**
     * Test mocking an unknown alias raises.
     *
     * @return void
     */
    public function testGetMockForCollectionMissing(): void
    {
        $probe = new TraitProbe('probe');

        $this->expectException(MissingCollectionException::class);
        $probe->getMockForCollection('NoSuchCollection');
    }

    /**
     * Test the fixture strategy falls back to truncate for Mongo fixtures.
     *
     * @return void
     */
    public function testGetFixtureStrategy(): void
    {
        $plain = new TraitProbe('probe');
        $plain->setFixtureNames([]);
        $this->assertInstanceOf(
            FixtureStrategyInterface::class,
            $plain->exposeFixtureStrategy(),
        );

        $mongo = new TraitProbe('probe');
        $mongo->setFixtureNames(['plugin.Crustum/Mongo.Articles']);
        $this->assertInstanceOf(
            TruncateStrategy::class,
            $mongo->exposeFixtureStrategy(),
        );
    }

    /**
     * Test the Mongo strategy honors configuration.
     *
     * @return void
     */
    public function testGetMongoFixtureStrategy(): void
    {
        $probe = new TraitProbe('probe');

        $this->assertInstanceOf(
            TruncateStrategy::class,
            $probe->exposeMongoFixtureStrategy(),
        );

        Configure::write('TestSuite.mongoFixtureStrategy', TruncateStrategy::class);
        try {
            $this->assertInstanceOf(
                TruncateStrategy::class,
                $probe->exposeMongoFixtureStrategy(),
            );
        } finally {
            Configure::delete('TestSuite.mongoFixtureStrategy');
        }
    }

    /**
     * Test fixture name resolution.
     *
     * @param string $name Fixture name.
     * @param class-string<\Crustum\Mongo\TestSuite\MongoFixtureInterface>|null $expected
     * @return void
     */
    #[DataProvider('fixtureNameProvider')]
    public function testResolveFixtureClass(string $name, ?string $expected): void
    {
        $probe = new TraitProbe('probe');

        $this->assertSame($expected, $probe->exposeResolveFixtureClass($name));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function fixtureNameProvider(): array
    {
        return [
            'no dot' => ['Articles', null],
            'core' => ['core.Articles', null],
            'app missing' => ['app.Articles', null],
            'unknown type' => ['unknown.Type', null],
            'mongo fixture' => [
                'plugin.Crustum/Mongo.Articles',
                ArticlesFixture::class,
            ],
        ];
    }
}
