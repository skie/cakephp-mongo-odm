<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM\Locator;

use Cake\Controller\Controller;
use Cake\Http\ServerRequest;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Locator\CollectionAwareTrait;
use UnexpectedValueException;

/**
 * Tests the CollectionAwareTrait for controllers.
 *
 * No `CoversClass` attribute on purpose: trait targets resolve to an empty
 * coverage filter (see `docs/working-memory/coverage-w1-status.md` F2).
 */
class CollectionAwareTraitTest extends TestCase
{
    /**
     * Host controller exposing the trait.
     *
     * @var \Cake\Controller\Controller
     */
    protected Controller $host;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        static::setAppNamespace();

        $this->host = new class (new ServerRequest()) extends Controller {
            use CollectionAwareTrait;

            /**
             * @param \Cake\Http\ServerRequest $request The request.
             */
            public function __construct(ServerRequest $request)
            {
                parent::__construct($request);
                $this->defaultTable = null;
            }
        };
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->host);

        parent::tearDown();
    }

    /**
     * Test an alias with a collection class resolves to a BaseCollection.
     *
     * @return void
     */
    public function testFetchCollectionResolvesCollection(): void
    {
        $this->assertInstanceOf(BaseCollection::class, $this->host->fetchCollection('Test'));
    }

    /**
     * Test an alias without a collection class falls back to the table locator.
     *
     * @return void
     */
    public function testFetchCollectionFallsBackToTable(): void
    {
        $this->assertInstanceOf(Table::class, $this->host->fetchCollection('Orders'));
    }

    /**
     * Test a missing alias without a default table throws.
     *
     * @return void
     */
    public function testFetchCollectionWithoutAliasThrows(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->host->fetchCollection();
    }

    /**
     * Test magic property access resolves collections.
     *
     * @return void
     */
    public function testGetResolvesCollection(): void
    {
        $this->assertInstanceOf(BaseCollection::class, $this->host->Test);
    }
}
