<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\ODM;

use AssertionError;
use Cake\Database\TypeMap;
use Cake\Datasource\ConnectionManager;
use Crustum\Mongo\ODM\EagerLoadable;
use Crustum\Mongo\ODM\EagerLoader;
use Crustum\Mongo\ODM\Query\SelectQuery;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;

use function Crustum\Mongo\Database\Expression\greaterThan;

/**
 * Tests EagerLoader
 *
 * @ported-from \Cake\Test\TestCase\ORM\EagerLoaderTest
 */
#[CoversClass(EagerLoader::class)]
class EagerLoaderTest extends TestCase
{
    /**
     * @var \Cake\Datasource\ConnectionInterface
     */
    protected $connection;

    /**
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected $collection;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $clientsTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $ordersTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $orderTypesTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $stuffTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $stuffTypesTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $companiesTypeMap;

    /**
     * @var \Cake\Database\TypeMap
     */
    protected $categoriesTypeMap;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = ConnectionManager::get('test_mongo');
        $schema = [
            'id' => ['type' => 'integer'],
            '_constraints' => [
                'primary' => ['type' => 'primary', 'columns' => ['id']],
            ],
        ];
        $schema1 = [
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'phone' => ['type' => 'string'],
            '_constraints' => [
                'primary' => ['type' => 'primary', 'columns' => ['id']],
            ],
        ];
        $schema2 = [
            'id' => ['type' => 'integer'],
            'total' => ['type' => 'string'],
            'placed' => ['type' => 'datetime'],
            '_constraints' => [
                'primary' => ['type' => 'primary', 'columns' => ['id']],
            ],
        ];
        $this->collection = $this->getCollectionLocator()->get('foo', ['schema' => $schema]);
        $collection = $this->collection;

        $clients = $this->getCollectionLocator()->get('clients', ['schema' => $schema1]);
        $orders = $this->getCollectionLocator()->get('orders', ['schema' => $schema2]);
        $companies = $this->getCollectionLocator()->get('companies', ['schema' => $schema, 'collection' => 'organizations']);
        $this->getCollectionLocator()->get('orderTypes', ['schema' => $schema]);
        $stuff = $this->getCollectionLocator()->get('stuff', ['schema' => $schema, 'collection' => 'things']);
        $this->getCollectionLocator()->get('stuffTypes', ['schema' => $schema]);
        $this->getCollectionLocator()->get('categories', ['schema' => $schema]);

        $collection->belongsTo('clients');
        $clients->hasOne('orders');
        $clients->belongsTo('companies');

        $orders->belongsTo('orderTypes');
        $orders->hasOne('stuff');

        $stuff->belongsTo('stuffTypes');
        $companies->belongsTo('categories');

        $this->clientsTypeMap = new TypeMap([
            'clients.id' => 'integer',
            'id' => 'integer',
            'clients.name' => 'string',
            'name' => 'string',
            'clients.phone' => 'string',
            'phone' => 'string',
            'clients__id' => 'integer',
            'clients__name' => 'string',
            'clients__phone' => 'string',
        ]);
        $this->ordersTypeMap = new TypeMap([
            'orders.id' => 'integer',
            'id' => 'integer',
            'orders.total' => 'string',
            'total' => 'string',
            'orders.placed' => 'datetime',
            'placed' => 'datetime',
            'orders__id' => 'integer',
            'orders__total' => 'string',
            'orders__placed' => 'datetime',
        ]);
        $this->orderTypesTypeMap = new TypeMap([
            'orderTypes.id' => 'integer',
            'id' => 'integer',
            'orderTypes__id' => 'integer',
        ]);
        $this->stuffTypeMap = new TypeMap([
            'stuff.id' => 'integer',
            'id' => 'integer',
            'stuff__id' => 'integer',
        ]);
        $this->stuffTypesTypeMap = new TypeMap([
            'stuffTypes.id' => 'integer',
            'id' => 'integer',
            'stuffTypes__id' => 'integer',
        ]);
        $this->companiesTypeMap = new TypeMap([
            'companies.id' => 'integer',
            'id' => 'integer',
            'companies__id' => 'integer',
        ]);
        $this->categoriesTypeMap = new TypeMap([
            'categories.id' => 'integer',
            'id' => 'integer',
            'categories__id' => 'integer',
        ]);
    }

    /**
     * Top-level and nested belongsTo/hasOne containments attach as `$lookup`
     * (SQL JOIN analog). Nested results are moved under the parent property
     * after `$unwind` so hydration sees `client.order`, not a root sibling.
     */
    public function testContainToJoinsOneLevel(): void
    {
        $contains = [
            'clients' => [
                'orders' => [
                    'orderTypes',
                    'stuff' => ['stuffTypes'],
                ],
                'companies' => [
                    'foreignKey' => 'organization_id',
                    'categories',
                ],
            ],
        ];

        $query = new SelectQuery($this->collection);
        $loader = new EagerLoader();
        $loader->contain($contains);

        $query->select(['_id']);
        $loader->attachAssociations($query, $this->collection);

        $hasOne = static fn(string $from, string $as, string $local, string $foreign): array => ['$lookup' => [
            'from' => $from,
            'as' => $as,
            'let' => ['bindingValue' => '$' . $local],
            'pipeline' => [
                ['$match' => ['$expr' => ['$and' => [
                    ['$ne' => ['$$bindingValue', null]],
                    ['$eq' => ['$' . $foreign, '$$bindingValue']],
                ]]]],
                ['$limit' => 1],
            ],
        ]];
        $belongsTo = static fn(string $from, string $as, string $local): array => ['$lookup' => [
            'from' => $from,
            'as' => $as,
            'localField' => $local,
            'foreignField' => '_id',
        ]];
        $unwind = static fn(string $as): array => ['$unwind' => [
            'path' => '$' . $as,
            'preserveNullAndEmptyArrays' => true,
        ]];
        $nest = static fn(string $path, string $as): array => [
            ['$addFields' => [$path => '$' . $as]],
            ['$unset' => $as],
        ];

        $this->assertSame([
            $belongsTo('clients', 'client', 'client_id'),
            $unwind('client'),
            $hasOne('orders', 'client__order', 'client._id', 'client_id'),
            $unwind('client__order'),
            ...$nest('client.order', 'client__order'),
            $belongsTo('order_types', 'client__order__order_type', 'client.order.order_type_id'),
            $unwind('client__order__order_type'),
            ...$nest('client.order.order_type', 'client__order__order_type'),
            $hasOne('things', 'client__order__stuff', 'client.order._id', 'order_id'),
            $unwind('client__order__stuff'),
            ...$nest('client.order.stuff', 'client__order__stuff'),
            $belongsTo('stuff_types', 'client__order__stuff__stuff_type', 'client.order.stuff.stuff_type_id'),
            $unwind('client__order__stuff__stuff_type'),
            ...$nest('client.order.stuff.stuff_type', 'client__order__stuff__stuff_type'),
            $belongsTo('organizations', 'client__company', 'client.organization_id'),
            $unwind('client__company'),
            ...$nest('client.company', 'client__company'),
            $belongsTo('categories', 'client__company__category', 'client.company.category_id'),
            $unwind('client__company__category'),
            ...$nest('client.company.category', 'client__company__category'),
        ], $loader->getAttachedPipeline());

        $this->assertSame([], $loader->getExternalAssociations());

        $companies = $loader->normalized($this->collection)['clients']->associations()['companies'];
        $this->assertSame('organization_id', $companies->getConfig()['foreignKey']);
    }

    /**
     * Tests setting containments using dot notation, additionally proves that options
     * are not overwritten when combining dot notation and array notation
     */
    public function testContainDotNotation(): void
    {
        $loader = new EagerLoader();
        $loader->contain([
            'clients.orders.stuff',
            'clients.companies.categories' => ['conditions' => ['a' => greaterThan(1)]],
        ]);
        $expected = [
            'clients' => [
                'orders' => [
                    'stuff' => [],
                ],
                'companies' => [
                    'categories' => [
                        'conditions' => ['a' => greaterThan(1)],
                    ],
                ],
            ],
        ];
        $this->assertEquals($expected, $loader->getContain());
        $loader->contain([
            'clients.orders' => ['fields' => ['a', 'b']],
            'clients' => ['sort' => ['a' => 'desc']],
        ]);

        $expected['clients']['orders'] += ['fields' => ['a', 'b']];
        $expected['clients'] += ['sort' => ['a' => 'desc']];
        $this->assertEquals($expected, $loader->getContain());
    }

    /**
     * Tests setting containments using direct key value pairs works just as with key array.
     */
    public function testContainKeyValueNotation(): void
    {
        $loader = new EagerLoader();
        $loader->contain([
            'clients',
            'companies' => 'categories',
        ]);
        $expected = [
            'clients' => [],
            'companies' => [
                'categories' => [],
            ],
        ];
        $this->assertEquals($expected, $loader->getContain());
    }

    /**
     * Tests that it is possible to pass a function as the array value for contain
     */
    public function testContainClosure(): void
    {
        $builder = function ($query): void {
        };
        $loader = new EagerLoader();
        $loader->contain([
            'clients.orders.stuff' => ['fields' => ['a']],
            'clients' => $builder,
        ]);

        $expected = [
            'clients' => [
                'orders' => [
                    'stuff' => ['fields' => ['a']],
                ],
                'queryBuilder' => $builder,
            ],
        ];
        $this->assertEquals($expected, $loader->getContain());

        $loader = new EagerLoader();
        $loader->contain([
            'clients.orders.stuff' => ['fields' => ['a']],
            'clients' => ['queryBuilder' => $builder],
        ]);
        $this->assertEquals($expected, $loader->getContain());
    }

    /**
     * Tests using the same signature as matching with contain
     */
    public function testContainSecondSignature(): void
    {
        $builder = function ($query): void {
        };
        $loader = new EagerLoader();
        $loader->contain('clients', $builder);

        $expected = [
            'clients' => [
                'queryBuilder' => $builder,
            ],
        ];
        $this->assertEquals($expected, $loader->getContain());
    }

    /**
     * Tests passing an array of associations with a query builder
     */
    public function testContainSecondSignatureInvalid(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $builder = function ($query): void {
        };
        $loader = new EagerLoader();
        $loader->contain(['clients'], $builder);

        $expected = [
            'clients' => [
                'queryBuilder' => $builder,
            ],
        ];
        $this->assertEquals($expected, $loader->getContain());
    }

    /**
     * Tests that query builders are stacked
     */
    public function testContainMergeBuilders(): void
    {
        $loader = new EagerLoader();
        $loader->contain([
            'clients' => fn($query) => $query->select(['a']),
        ]);
        $loader->contain([
            'clients' => fn($query) => $query->select(['b']),
        ]);
        $builder = $loader->getContain()['clients']['queryBuilder'];
        $collection = $this->getCollectionLocator()->get('foo');
        $query = new SelectQuery($collection);
        $query = $builder($query);
        $this->assertEquals(['a' => 1, 'b' => 1], $query->clause('select'));
    }

    /**
     * Contained association fields stay on the loadable config (Mongo field map),
     * not as SQL `alias__field` entries on the source projection.
     */
    public function testContainToFieldsPredefined(): void
    {
        $contains = [
            'clients' => [
                'fields' => ['name', 'company_id', 'clients.telephone'],
                'orders' => [
                    'fields' => ['total', 'placed'],
                ],
            ],
        ];

        $collection = $this->collection;
        $query = new SelectQuery($collection);
        $loader = new EagerLoader();
        $loader->contain($contains);

        $query->select(['_id']);
        $loader->attachAssociations($query, $collection);

        $select = $query->clause('select');
        $this->assertSame(1, $select['_id']);
        $this->assertArrayNotHasKey('clients__name', $select);
        $this->assertArrayNotHasKey('orders__total', $select);

        $normalized = $loader->normalized($collection);
        $this->assertSame(
            ['name', 'company_id', 'clients.telephone'],
            $normalized['clients']->getConfig()['fields'],
        );
        $this->assertSame(
            ['total', 'placed'],
            $normalized['clients']->associations()['orders']->getConfig()['fields'],
        );
    }

    /**
     * Default contain does not flatten association columns onto the source
     * projection; explicit `fields` stay on the loadable config.
     */
    public function testContainToFieldsDefault(): void
    {
        $contains = ['clients' => ['orders']];

        $query = new SelectQuery($this->collection);
        $query->select(['_id'])->contain($contains);
        $query->getEagerLoader()->attachAssociations($query, $this->collection);
        $select = $query->clause('select');
        $this->assertSame(1, $select['_id']);
        $this->assertArrayNotHasKey('clients__name', $select);
        $this->assertArrayNotHasKey('clients__id', $select);

        $contains['clients']['fields'] = ['name'];
        $query = new SelectQuery($this->collection);
        $loader = new EagerLoader();
        $loader->contain($contains);

        $query->select(['_id']);
        $loader->attachAssociations($query, $this->collection);
        $this->assertSame(
            ['name'],
            $loader->normalized($this->collection)['clients']->getConfig()['fields'],
        );

        $contains['clients']['fields'] = [];
        $contains['clients']['orders']['fields'] = false;
        $query = new SelectQuery($this->collection);
        $loader = new EagerLoader();
        $loader->contain($contains);

        $query->select(['_id']);
        $loader->attachAssociations($query, $this->collection);
        $orders = $loader->normalized($this->collection)['clients']->associations()['orders'];
        $this->assertFalse($orders->getConfig()['fields']);
    }

    /**
     * Tests that the path for getting to a deep association is materialized in an
     * array key
     */
    public function testNormalizedPath(): void
    {
        $contains = [
            'clients' => [
                'orders' => [
                    'orderTypes',
                    'stuff' => ['stuffTypes'],
                ],
                'companies' => [
                    'categories',
                ],
            ],
        ];

        $loader = new EagerLoader();
        $loader->contain($contains);

        $normalized = $loader->normalized($this->collection);
        $this->assertSame('clients', $normalized['clients']->aliasPath());
        $this->assertSame('client', $normalized['clients']->propertyPath());

        $assocs = $normalized['clients']->associations();
        $this->assertSame('clients.orders', $assocs['orders']->aliasPath());
        $this->assertSame('client.order', $assocs['orders']->propertyPath());

        $assocs = $assocs['orders']->associations();
        $this->assertSame('clients.orders.orderTypes', $assocs['orderTypes']->aliasPath());
        $this->assertSame('client.order.order_type', $assocs['orderTypes']->propertyPath());
        $this->assertSame('clients.orders.stuff', $assocs['stuff']->aliasPath());
        $this->assertSame('client.order.stuff', $assocs['stuff']->propertyPath());

        $assocs = $assocs['stuff']->associations();
        $this->assertSame(
            'clients.orders.stuff.stuffTypes',
            $assocs['stuffTypes']->aliasPath(),
        );
        $this->assertSame(
            'client.order.stuff.stuff_type',
            $assocs['stuffTypes']->propertyPath(),
        );
    }

    /**
     * Tests that the paths for matching containments point to _matchingData.
     */
    public function testNormalizedMatchingPath(): void
    {
        $loader = new EagerLoader();
        $loader->setMatching('clients');

        $assocs = $loader->attachableAssociations($this->collection);

        $this->assertSame('clients', $assocs['clients']->aliasPath());
        $this->assertSame('_matchingData.clients', $assocs['clients']->propertyPath());
    }

    /**
     * Tests that the paths for deep matching containments point to _matchingData.
     */
    public function testNormalizedDeepMatchingPath(): void
    {
        $loader = new EagerLoader();
        $loader->setMatching('clients.orders');

        $assocs = $loader->attachableAssociations($this->collection);

        $this->assertSame('clients', $assocs['clients']->aliasPath());
        $this->assertSame('_matchingData.clients', $assocs['clients']->propertyPath());

        $assocs = $assocs['clients']->associations();
        $this->assertSame('clients.orders', $assocs['orders']->aliasPath());
        $this->assertSame('_matchingData.orders', $assocs['orders']->propertyPath());
    }

    /**
     * Test clearing containments but not matching joins.
     */
    public function testClearContain(): void
    {
        $contains = [
            'clients' => [
                'orders' => [
                    'orderTypes',
                    'stuff' => ['stuffTypes'],
                ],
                'companies' => [
                    'categories',
                ],
            ],
        ];

        $loader = new EagerLoader();
        $loader->contain($contains);
        $loader->setMatching('clients.addresses');

        $loader->clearContain();

        $result = $loader->normalized($this->collection);
        $this->assertEquals([], $result);
        $this->assertArrayHasKey('clients', $loader->getMatching());
    }

    /**
     * Auto-fields live on the query (not EagerLoader) — Mongo projection append.
     */
    public function testEnableAutoFields(): void
    {
        $query = new SelectQuery($this->collection);
        $this->assertNull($query->isAutoFieldsEnabled());
        $this->assertSame($query, $query->enableAutoFields());
        $this->assertTrue($query->isAutoFieldsEnabled());
        $this->assertSame($query, $query->disableAutoFields());
        $this->assertFalse($query->isAutoFieldsEnabled());
    }

    /**
     * Helper function sued to quoted both keys and values in an array in case
     * the test suite is running with auto quoting enabled
     *
     * @param array $elements
     * @return array
     */
    protected function quoteArray($elements): array
    {
        if ($this->connection->getDriver()->isAutoQuotingEnabled()) {
            $quoter = (fn($e) => $this->connection->getDriver()->quoteIdentifier($e));

            return array_combine(
                array_map($quoter, array_keys($elements)),
                array_map($quoter, array_values($elements)),
            );
        }

        return $elements;
    }

    /**
     * Asserts that matching('something') and setMatching('something') return consistent type.
     */
    public function testSetMatchingReturnType(): void
    {
        $loader = new EagerLoader();
        $result = $loader->setMatching('clients');
        $this->assertInstanceOf(EagerLoader::class, $result);
        $this->assertArrayHasKey('clients', $loader->getMatching());
    }

    /**
     * Test that calling setMatching without a builder preserves the existing queryBuilder.
     *
     * @see https://github.com/cakephp/cakephp/issues/19285
     */
    public function testSetMatchingPreservesExistingQueryBuilder(): void
    {
        $loader = new EagerLoader();
        $builderCalled = false;
        $loader->setMatching('clients', function ($q) use (&$builderCalled) {
            $builderCalled = true;

            return $q;
        });

        // Second call without builder should not override the first
        $loader->setMatching('clients');

        $matching = $loader->getMatching();
        $this->assertArrayHasKey('clients', $matching);
        $this->assertArrayHasKey('queryBuilder', $matching['clients']);
        $this->assertNotNull($matching['clients']['queryBuilder']);

        // Actually call the builder to verify it's preserved
        $matching['clients']['queryBuilder'](
            Mockery::mock(SelectQuery::class),
        );
        $this->assertTrue($builderCalled, 'Original queryBuilder should be preserved and called');
    }

    /**
     * Tests the in-pipeline attach lifecycle: attach once, no duplicate
     * stages on re-attach, and reset via clearAttachedPipeline().
     */
    public function testPipelineAttachedLifecycle(): void
    {
        $query = new SelectQuery($this->collection);
        $query->select(['_id'])->contain('clients');
        $loader = $query->getEagerLoader();

        $this->assertFalse($loader->isPipelineAttached());
        $this->assertFalse($loader->hasInPipelineLoads());

        $loader->attachAssociations($query, $this->collection);

        $this->assertTrue($loader->isPipelineAttached());
        $first = $loader->getAttachedPipeline();
        $this->assertNotEmpty($first);

        $loader->attachAssociations($query, $this->collection);
        $this->assertSame($first, $loader->getAttachedPipeline());

        $loader->clearAttachedPipeline();
        $this->assertFalse($loader->isPipelineAttached());
        $this->assertSame([], $loader->getAttachedPipeline());

        $loader->attachAssociations($query, $this->collection);
        $this->assertTrue($loader->isPipelineAttached());
        $this->assertSame($first, $loader->getAttachedPipeline());
    }

    /**
     * Tests that hasInPipelineLoads() tracks the matching loader and that
     * clearContain() keeps matching joins.
     */
    public function testHasInPipelineLoadsWithMatching(): void
    {
        $loader = new EagerLoader();
        $this->assertFalse($loader->hasInPipelineLoads());

        $loader->setMatching('clients');
        $this->assertTrue($loader->hasInPipelineLoads());

        $loader->clearContain();
        $this->assertTrue($loader->hasInPipelineLoads());
        $this->assertSame([], $loader->getExternalAssociations());
    }

    /**
     * Tests that contain() and matching() on the same alias coexist: the
     * contain is forced onto the external loader and matching uses a
     * distinct lookup alias.
     */
    public function testContainAndMatchingSameAlias(): void
    {
        $query = new SelectQuery($this->collection);
        $query->select(['_id'])
            ->contain('clients')
            ->matching('clients', fn($q) => $q->where(['name' => 'foo']));

        $loader = $query->getEagerLoader();
        $loader->attachAssociations($query, $this->collection);

        $this->assertNotEmpty($loader->getExternalAssociations());
        $this->assertNotEmpty($loader->associationsMap($this->collection));
        $this->assertArrayHasKey('clients', $loader->attachableAssociations($this->collection));

        $this->assertSame([], $query->toArray());
    }

    /**
     * Tests that dotted matching select fields are mapped onto the target.
     */
    public function testMatchingSelectFieldsMapToTarget(): void
    {
        $loader = new EagerLoader();
        $loader->setMatching('clients', fn($q) => $q->select(['clients.id', 'clients.name']));

        $normalized = $loader->attachableAssociations($this->collection);
        $fields = $normalized['clients']->getConfig()['fields'] ?? null;
        $this->assertEquals(['_id' => 1, 'name' => 1], $fields);
    }

    /**
     * Tests that nested matching select fields split between parent and child.
     *
     * Parent-prefixed fields hoist to the parent config (with `id` mapped to
     * `_id`); child-prefixed and bare fields stay on the child node.
     */
    public function testNestedMatchingSelectFieldsSplitParentAndChild(): void
    {
        $loader = new EagerLoader();
        $loader->setMatching(
            'clients.orders',
            fn($q) => $q->select(['clients.id', 'clients.name', 'orders.total', 'placed']),
        );

        $normalized = $loader->attachableAssociations($this->collection);

        $clientsFields = $normalized['clients']->getConfig()['fields'] ?? null;
        $this->assertEquals(['_id' => 1, 'name' => 1], $clientsFields);

        $orders = $normalized['clients']->associations()['orders'] ?? null;
        $this->assertNotNull($orders);
        $this->assertEquals(['total' => 1, 'placed' => 1], $orders->getConfig()['fields'] ?? null);
    }

    /**
     * Tests that list-shaped matching fields map to a projection.
     */
    public function testMatchingListFieldsMapToProjection(): void
    {
        $loader = new EagerLoader();
        $loader->setMatching('clients', null, ['fields' => ['name', 'phone']]);

        $normalized = $loader->attachableAssociations($this->collection);
        $fields = $normalized['clients']->getConfig()['fields'] ?? null;
        $this->assertEquals(['name' => 1, 'phone' => 1], $fields);
    }

    /**
     * Tests that a child node without an association instance keeps bare fields.
     *
     * Hand-built nodes carry no instance, so the child prefixes fall back to
     * an empty list instead of the association aliases.
     */
    public function testMatchingSelectFieldsWithoutChildInstance(): void
    {
        $association = $this->collection->getAssociation('clients');
        $parent = new EagerLoadable('clients', $association, ['matching' => true], 'clients', 'clients');
        $child = new EagerLoadable('orders', null, ['matching' => true, 'fields' => ['total' => 1]]);
        $parent->setAssociations(['orders' => $child]);

        $method = new ReflectionMethod(EagerLoader::class, 'assignMatchingSelectFields');
        $method->invoke(new EagerLoader(), $parent);

        $this->assertSame(['total' => 1], $child->getConfig()['fields'] ?? null);
    }

    /**
     * Tests that two matching paths sharing a short alias are rejected.
     */
    public function testMatchingJoinAliasConflictThrows(): void
    {
        $companies = $this->getCollectionLocator()->get('companies');
        $companies->belongsTo('orders');

        $loader = new EagerLoader();
        $loader->setMatching('clients.orders');
        $loader->setMatching('clients.companies.orders');

        $query = new SelectQuery($this->collection);
        $this->expectException(AssertionError::class);
        $this->expectExceptionMessage('You cannot join with `clients.companies.orders`');
        $loader->attachAssociations($query, $this->collection);
    }

    /**
     * Tests that normalized() exposes the contain tree as EagerLoadable nodes
     * with alias, property and strategy metadata.
     */
    public function testNormalizedLoadableExposesContainTree(): void
    {
        $query = $this->collection->find()->contain(['clients.orders']);
        $loadables = $query->getEagerLoader()->normalized($this->collection);

        $this->assertArrayHasKey('clients', $loadables);
        $clients = $loadables['clients'];

        $association = $this->collection->getAssociation('clients');
        $this->assertSame('clients', $clients->name());
        $this->assertSame($association, $clients->instance());
        $this->assertSame('clients', $clients->aliasPath());
        $this->assertSame($association->getProperty(), $clients->propertyPath());
        $this->assertTrue($clients->canBeJoined());
        $this->assertNull($clients->forMatching());
        $this->assertSame('clients', $clients->targetProperty());
        $this->assertSame('lookup', $clients->getConfig()['strategy']);

        $this->assertArrayHasKey('orders', $clients->associations());
        $orders = $clients->associations()['orders'];
        $this->assertSame('clients.orders', $orders->aliasPath());
        $nestedAssociation = $association->getTarget()->getAssociation('orders');
        $this->assertSame(
            $association->getProperty() . '.' . $nestedAssociation->getProperty(),
            $orders->propertyPath(),
        );

        $matchingQuery = $this->collection->find()->contain(['clients' => ['matching' => true]]);
        $matchingNode = $matchingQuery->getEagerLoader()->normalized($this->collection)['clients'];
        $this->assertTrue($matchingNode->forMatching());
    }

    /**
     * Tests EagerLoadable config mutation, cloning and contain round-trip
     * through a normalized contain tree.
     */
    public function testLoadableConfigMutationCloneAndContainRoundTrip(): void
    {
        $query = $this->collection->find()->contain(['clients' => ['fields' => ['name']]]);
        $clients = $query->getEagerLoader()->normalized($this->collection)['clients'];
        $this->assertSame(['name'], $clients->getConfig()['fields']);

        $clients->setConfig(['strategy' => 'lookup'] + $clients->getConfig());
        $this->assertSame('lookup', $clients->getConfig()['strategy']);
        $clients->setCanBeJoined(true);
        $this->assertTrue($clients->canBeJoined());

        $clone = clone $clients;
        $this->assertSame($clients->getConfig(), $clone->getConfig());
        $this->assertSame($clients->aliasPath(), $clone->aliasPath());

        $asContain = $clients->asContainArray();
        $this->assertArrayHasKey('clients', $asContain);
        $this->assertArrayHasKey('config', $asContain['clients']);
        $this->assertArrayHasKey('associations', $asContain['clients']);
        $this->assertSame('lookup', $asContain['clients']['config']['strategy']);
    }

    /**
     * Tests nested association management on an EagerLoadable node.
     */
    public function testLoadableNestedAssociationManagement(): void
    {
        $query = $this->collection->find()->contain(['clients.orders']);
        $clients = $query->getEagerLoader()->normalized($this->collection)['clients'];
        $this->assertCount(1, $clients->associations());

        $orders = $clients->associations()['orders'];
        $clone = clone $clients;
        $this->assertArrayHasKey('orders', $clone->associations());
        $this->assertNotSame($orders, $clone->associations()['orders']);

        $clients->setAssociations([]);
        $this->assertSame([], $clients->associations());
        $clients->addAssociation('orders', $orders);
        $this->assertSame(['orders'], array_keys($clients->associations()));
    }
}
