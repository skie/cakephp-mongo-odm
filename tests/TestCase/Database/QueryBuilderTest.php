<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\Expression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\Predicate;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function Crustum\Mongo\Database\Expression\between;
use function Crustum\Mongo\Database\Expression\comparison;
use function Crustum\Mongo\Database\Expression\equals;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\in;
use function Crustum\Mongo\Database\Expression\inOrNull;
use function Crustum\Mongo\Database\Expression\like;
use function Crustum\Mongo\Database\Expression\notEquals;
use function Crustum\Mongo\Database\Expression\notInOrNull;
use function Crustum\Mongo\Database\Expression\notLike;

/**
 * Tests QueryBuilder condition parsing helpers used by find and aggregation.
 */
#[CoversClass(QueryBuilder::class)]
class QueryBuilderTest extends TestCase
{
    /**
     * Test splitConditionKey separates field names from operator suffixes.
     *
     * @return void
     */
    public function testSplitConditionKey(): void
    {
        $this->assertSame(['age', '>'], QueryBuilder::splitConditionKey('age >'));
        $this->assertSame(['name', 'not like'], QueryBuilder::splitConditionKey('name NOT LIKE'));
        $this->assertSame(['Authors._id', 'in'], QueryBuilder::splitConditionKey('Authors._id IN'));
        $this->assertSame(['title', 'like'], QueryBuilder::splitConditionKey('title LIKE'));
        $this->assertSame(['title', 'regex'], QueryBuilder::splitConditionKey('title REGEX'));
        $this->assertSame(['highlighted', '='], QueryBuilder::splitConditionKey('highlighted'));
    }

    /**
     * Test isLogicalKey recognizes Cake and Mongo conjunction keys.
     *
     * @return void
     */
    public function testIsLogicalKey(): void
    {
        $this->assertTrue(QueryBuilder::isLogicalKey('OR'));
        $this->assertTrue(QueryBuilder::isLogicalKey('$and'));
        $this->assertTrue(QueryBuilder::isLogicalKey('NOT'));
        $this->assertFalse(QueryBuilder::isLogicalKey('title'));
        $this->assertFalse(QueryBuilder::isLogicalKey('title LIKE'));
    }

    /**
     * Test ne and notIn compile through the expression objects.
     *
     * @return void
     */
    public function testNeAndNotIn(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['_id' => ['$ne' => '000000000000000000000001']],
            $builder->ne('_id', '000000000000000000000001')->getConditions(),
        );
        $this->assertSame(
            ['status' => ['$nin' => [null, []]]],
            $builder->notIn('status', [null, []])->getConditions(),
        );
    }

    /**
     * Test where() with an expression keeps BSON scalars intact.
     *
     * Expression conditions merge via `getConditions()`, not a JSON
     * round-trip, so `ObjectId`/`UTCDateTime` values survive with their
     * types instead of degrading to extended-JSON arrays.
     *
     * @return void
     */
    public function testWhereExpressionPreservesBsonScalars(): void
    {
        $id = new ObjectId('000000000000000000000001');
        $date = new UTCDateTime(1174257923000);
        $builder = new QueryBuilder();
        $builder->where(
            (new QueryExpression())
                ->equals('_id', $id)
                ->equals('created', $date),
        );

        $conditions = $builder->getConditions();
        $this->assertInstanceOf(ObjectId::class, $conditions['_id']);
        $this->assertSame('000000000000000000000001', (string)$conditions['_id']);
        $this->assertInstanceOf(UTCDateTime::class, $conditions['created']);
        $this->assertSame($date->toDateTime()->format('U'), $conditions['created']->toDateTime()->format('U'));
    }

    /**
     * Test conditionFields strips operators and optional aliases.
     *
     * @return void
     */
    public function testConditionFields(): void
    {
        $builder = new QueryBuilder();
        $builder->setFieldResolver(static function (string $field): string {
            $dot = strpos($field, '.');
            if ($dot === false) {
                return $field;
            }

            return substr($field, $dot + 1);
        });

        $fields = $builder->conditionFields([
            'Tags.name' => like('tag%'),
            'Tags.age' => greaterThan(18),
            'OR' => ['Tags.name' => 'x'],
            '$and' => [['Tags.name' => 'y']],
        ]);

        $this->assertSame(['name', 'age'], $fields);
    }

    /**
     * Test aggregationCompare compiles Cake where keys through parseCondition.
     *
     * @return void
     */
    public function testAggregationCompare(): void
    {
        $compiler = new QueryBuilder();
        $func = new FunctionsBuilder();

        $this->assertSame(
            ['$eq' => ['$$item.highlighted', true]],
            $compiler->aggregationCompare($func, '$$item.highlighted', 'highlighted', true)->getConditions(),
        );
        $this->assertSame(
            ['$gt' => ['$$item.age', 18]],
            $compiler->aggregationCompare($func, '$$item.age', 'age', greaterThan(18))->getConditions(),
        );
        $this->assertSame(
            ['$in' => ['$$item._id', [1, 2]]],
            $compiler->aggregationCompare($func, '$$item._id', '_id', in([1, 2]))->getConditions(),
        );
        $this->assertSame(
            ['$regexMatch' => ['input' => '$$item.name', 'regex' => '^tag.*$']],
            $compiler->aggregationCompare($func, '$$item.name', 'name', like('tag%'))->getConditions(),
        );
        $this->assertSame(
            ['$not' => ['$regexMatch' => ['input' => '$$item.name', 'regex' => '^foo.*$']]],
            $compiler->aggregationCompare($func, '$$item.name', 'name', notLike('foo%'))->getConditions(),
        );
        $this->assertSame(
            ['$ne' => ['$$item.status', 'draft']],
            $compiler->aggregationCompare($func, '$$item.status', 'status', notEquals('draft'))->getConditions(),
        );
        $this->assertSame(
            ['$regexMatch' => ['input' => '$$item.title', 'regex' => '^Title #2$']],
            $compiler->aggregationCompare($func, '$$item.title', 'title', comparison('$regex', '^Title #2$'))->getConditions(),
        );
    }

    /**
     * Test parse compiles LIKE and REGEX the same way find filters do,
     * for both legacy keys and predicate spellings.
     *
     * @return void
     */
    public function testParseLikeAndRegex(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['title' => ['$regex' => '^Title.*$']],
            $builder->parse(['title LIKE' => 'Title%']),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title #2$']],
            $builder->parse(['title REGEX' => '^Title #2$']),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title.*$']],
            $builder->parse(['title' => like('Title%')]),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title #2$']],
            $builder->parse(['title' => comparison('$regex', '^Title #2$')]),
        );
    }

    /**
     * Supplies legacy operator-bearing keys and their BSON shapes.
     *
     * Mirrors the upstream operator-key matrix: legacy spelling keeps
     * working alongside predicates.
     *
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function legacyOperatorKeyProvider(): array
    {
        return [
            'greater than' => [['age >' => 18], ['age' => ['$gt' => 18]]],
            'greater than or equals' => [['age >=' => 18], ['age' => ['$gte' => 18]]],
            'less than' => [['age <' => 18], ['age' => ['$lt' => 18]]],
            'less than or equals' => [['age <=' => 18], ['age' => ['$lte' => 18]]],
            'not equals' => [['author_id !=' => 1], ['author_id' => ['$ne' => 1]]],
            'not equals ansi' => [['author_id <>' => 1], ['author_id' => ['$ne' => 1]]],
            'like' => [['name LIKE' => 'pat%'], ['name' => ['$regex' => '^pat.*$']]],
            'not like' => [['name NOT LIKE' => 'pat%'], ['name' => ['$not' => ['$regex' => '^pat.*$']]]],
            'in' => [['id IN' => [1, 2]], ['id' => ['$in' => [1, 2]]]],
            'not in' => [['id NOT IN' => [1, 2]], ['id' => ['$nin' => [1, 2]]]],
            'between' => [['age between' => [1, 10]], ['age' => ['$gte' => 1, '$lte' => 10]]],
            'is null' => [['deleted IS' => null], ['deleted' => ['$exists' => false]]],
            'is not null' => [['deleted IS NOT' => null], ['deleted' => ['$exists' => true]]],
            'is not with value' => [['deleted IS NOT' => 5], ['deleted' => ['$ne' => 5]]],
            'is with value' => [['deleted IS' => 5], ['deleted' => 5]],
            'regex' => [['title REGEX' => '^Title'], ['title' => ['$regex' => '^Title']]],
            'not regex' => [
                ['title NOT REGEX' => '^Tmp'],
                ['title' => ['$not' => ['$regex' => '^Tmp']]],
            ],
        ];
    }

    /**
     * Test legacy operator-bearing keys keep parsing to BSON filters.
     *
     * @param array<string, mixed> $conditions The legacy conditions.
     * @param array<string, mixed> $expected The expected filter.
     * @return void
     */
    #[DataProvider('legacyOperatorKeyProvider')]
    public function testLegacyOperatorKeys(array $conditions, array $expected): void
    {
        $builder = new QueryBuilder();

        $this->assertSame($expected, $builder->parse($conditions));
    }

    /**
     * Test sliceProjection builds the find-projection `$slice` spec.
     *
     * Unlike `FunctionsBuilder::slice()` (the aggregation-expression form),
     * this is the find-projection form for `options.projection`.
     *
     * @return void
     */
    public function testSliceProjection(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['addresses' => ['$slice' => [0, 10]]],
            $builder->sliceProjection('addresses', 0, 10)->getConditions(),
        );
        $this->assertSame(
            ['addresses' => ['$slice' => [20, 10]]],
            $builder->sliceProjection('addresses', 20, 10)->getConditions(),
        );
    }

    /**
     * Test elemMatch compiles the shared `{field: {$elemMatch}}` fragment.
     *
     * The same fragment serves `$match` filters and find projections.
     *
     * @return void
     */
    public function testElemMatch(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['addresses' => ['$elemMatch' => ['city' => 'LA']]],
            $builder->elemMatch('addresses', ['city' => 'LA'])->getConditions(),
        );
    }

    /**
     * Test the slice projection spec participates in tree walking.
     *
     * @return void
     */
    public function testSliceProjectionTraverse(): void
    {
        $expression = (new QueryBuilder())->sliceProjection('addresses', 0, 10);
        $visited = [];
        $expression->traverse(static function (mixed $node) use (&$visited): void {
            $visited[] = $node;
        });
        $this->assertSame([$expression], $visited);
    }

    /**
     * Test newExpr builds a QueryExpression with the given conditions.
     *
     * @return void
     */
    public function testNewExpr(): void
    {
        $builder = new QueryBuilder();

        $expression = $builder->newExpr(['author_id' => 1]);
        $this->assertInstanceOf(QueryExpression::class, $expression);
        $this->assertSame('$and', $expression->getConjunction());
        $this->assertSame(['author_id' => 1], $expression->getConditions());

        $this->assertSame([], $builder->newExpr()->getConditions());
        $orExpression = $builder->newExpr(['a' => 1], '$or');
        $this->assertSame(['$or' => [['a' => 1]]], $orExpression->getConditions());
    }

    /**
     * Test the comparison, in, and exists factory methods.
     *
     * @return void
     */
    public function testFactoryComparisonInAndExists(): void
    {
        $builder = new QueryBuilder();

        $this->assertInstanceOf(ComparisonExpression::class, $builder->comparison('age', 18, '>'));
        $this->assertSame(['age' => ['$gt' => 18]], $builder->comparison('age', 18, '>')->getConditions());
        $this->assertSame(['id' => ['$in' => [1, 2]]], $builder->in('id', [1, 2])->getConditions());
        $this->assertSame(
            ['deleted' => ['$exists' => true]],
            $builder->exists('deleted')->getConditions(),
        );
        $this->assertSame(
            ['deleted' => ['$exists' => false]],
            $builder->exists('deleted', false)->getConditions(),
        );
    }

    /**
     * Test the between, regex, and all factory methods.
     *
     * @return void
     */
    public function testFactoryBetweenRegexAndAll(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['age' => ['$gte' => 1, '$lte' => 10]],
            $builder->between('age', 1, 10)->getConditions(),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title']],
            $builder->regex('title', '^Title')->getConditions(),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title', '$options' => 'i']],
            $builder->regex('title', '^Title', 'i')->getConditions(),
        );
        $this->assertSame(
            ['tags' => ['$all' => ['a', 'b']]],
            $builder->all('tags', ['a', 'b'])->getConditions(),
        );
    }

    /**
     * Test the comparison shortcut helpers.
     *
     * @return void
     */
    public function testComparisonShortcuts(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(['age' => ['$gt' => 18]], $builder->greaterThan('age', 18)->getConditions());
        $this->assertSame(['age' => ['$lt' => 18]], $builder->lessThan('age', 18)->getConditions());
        $this->assertSame(
            ['age' => ['$gte' => 18]],
            $builder->greaterThanOrEquals('age', 18)->getConditions(),
        );
        $this->assertSame(
            ['age' => ['$lte' => 18]],
            $builder->lessThanOrEquals('age', 18)->getConditions(),
        );
        $this->assertSame(['name' => 'x'], $builder->equals('name', 'x')->getConditions());
    }

    /**
     * Test the and/or combinators join expressions with the conjunction.
     *
     * @return void
     */
    public function testAndOrCombinators(): void
    {
        $builder = new QueryBuilder();

        $and = $builder->and(['a' => 1], ['b' => 2]);
        $this->assertInstanceOf(QueryExpression::class, $and);
        $this->assertSame(['a' => 1, 'b' => 2], $and->getConditions());

        $or = $builder->or(['a' => 1], ['b' => 2]);
        $this->assertInstanceOf(QueryExpression::class, $or);
        $this->assertSame(['$or' => [['a' => 1], ['b' => 2]]], $or->getConditions());

        $nor = $builder->nor(['a' => 1], ['b' => 2]);
        $this->assertInstanceOf(QueryExpression::class, $nor);
        $this->assertSame(['$nor' => [['a' => 1], ['b' => 2]]], $nor->getConditions());
    }

    /**
     * Test NOR as a first-level condition key, mirroring AND/OR.
     *
     * @return void
     */
    public function testNorFirstLevelKey(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['$nor' => [['a' => 1], ['b' => 2]]],
            $builder->parse(['NOR' => [['a' => 1], ['b' => 2]]]),
        );
        $this->assertSame(
            ['$nor' => [['a' => 1], ['b' => 2]]],
            $builder->parse(['nor' => [['a' => 1], ['b' => 2]]]),
        );
        $this->assertSame(
            ['$nor' => [['a' => 1]]],
            $builder->parse(['NOR' => ['a' => 1]]),
        );
        $this->assertSame(
            ['$and' => [['$nor' => [['a' => 1]]]]],
            $builder->parse(['AND' => ['NOR' => ['a' => 1]]]),
        );
        $this->assertSame(
            ['$nor' => [['$nor' => [['a' => 1]]]]],
            $builder->parse(['NOR' => ['NOR' => ['a' => 1]]]),
        );
        $this->assertSame(
            ['$nor' => []],
            $builder->parse(['NOR' => []]),
        );
    }

    /**
     * Test the geospatial factory methods.
     *
     * @return void
     */
    public function testGeoExpressions(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['loc' => ['$near' => ['$geometry' => ['type' => 'Point', 'coordinates' => [10.5, 20.5]]]]],
            $builder->near('loc', 10.5, 20.5)->getConditions(),
        );
        $this->assertSame(
            [
                'loc' => [
                    '$near' => [
                        '$geometry' => ['type' => 'Point', 'coordinates' => [10.5, 20.5]],
                        '$maxDistance' => 100,
                        '$minDistance' => 10,
                    ],
                ],
            ],
            $builder->near('loc', 10.5, 20.5, ['maxDistance' => 100, 'minDistance' => 10])->getConditions(),
        );
        $this->assertSame(
            [
                'area' => [
                    '$geoWithin' => [
                        '$geometry' => ['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 1]]]],
                    ],
                ],
            ],
            $builder->geoWithin('area', [[0, 0], [1, 1]])->getConditions(),
        );
    }

    /**
     * Test not() negates single-field and multi-field conditions.
     *
     * @return void
     */
    public function testNotExpression(): void
    {
        $builder = new QueryBuilder();

        $single = $builder->not(['a' => 1]);
        $this->assertInstanceOf(MongoExpressionInterface::class, $single);
        $this->assertSame(['a' => ['$ne' => 1]], $single->getConditions());

        $this->assertSame(
            ['$nor' => ['$nor' => [['a' => 1, 'b' => 2]]]],
            $builder->not(['a' => 1, 'b' => 2])->getConditions(),
        );
        $this->assertSame(
            ['a' => ['$ne' => 1]],
            $builder->not(new ComparisonExpression('a', 1, '$eq'))->getConditions(),
        );
    }

    /**
     * Test the field resolver accessors.
     *
     * @return void
     */
    public function testFieldResolverAccessors(): void
    {
        $builder = new QueryBuilder();
        $this->assertNull($builder->getFieldResolver());
        $this->assertSame('title', $builder->resolveField('title'));

        $resolver = static fn(string $field): string => $field;
        $this->assertSame($builder, $builder->setFieldResolver($resolver));
        $this->assertSame($resolver, $builder->getFieldResolver());
        $this->assertSame('title', $builder->resolveField('title'));

        $this->assertSame($builder, $builder->setFieldResolver(null));
        $this->assertNull($builder->getFieldResolver());
    }

    /**
     * Test matchKeyScope classifies expression, group, and plain keys.
     *
     * @return void
     */
    public function testMatchKeyScope(): void
    {
        $this->assertSame('expr', QueryBuilder::matchKeyScope('$expr'));
        $this->assertSame('expr', QueryBuilder::matchKeyScope('$gt'));
        $this->assertSame('group', QueryBuilder::matchKeyScope('OR'));
        $this->assertSame('group', QueryBuilder::matchKeyScope('$and'));
        $this->assertSame('group', QueryBuilder::matchKeyScope('$nor'));
        $this->assertSame('group', QueryBuilder::matchKeyScope('$not'));
        $this->assertSame('group', QueryBuilder::matchKeyScope('NOT'));
        $this->assertSame('plain', QueryBuilder::matchKeyScope('title'));
    }

    /**
     * Test mapExpressionPaths rewrites only paths in expression context.
     *
     * @return void
     */
    public function testMapExpressionPaths(): void
    {
        $map = static fn(string $path): string => 'mapped_' . $path;

        $this->assertSame('title', QueryBuilder::mapExpressionPaths('title', $map));
        $this->assertSame(null, QueryBuilder::mapExpressionPaths(null, $map));
        $this->assertSame(5, QueryBuilder::mapExpressionPaths(5, $map));
        $this->assertSame(['title' => 'foo'], QueryBuilder::mapExpressionPaths(['title' => 'foo'], $map));
        $this->assertSame('mapped_a', QueryBuilder::mapExpressionPaths('$a', $map, true));
        $this->assertSame('$$a', QueryBuilder::mapExpressionPaths('$$a', $map, true));
        $this->assertSame('foo', QueryBuilder::mapExpressionPaths('foo', $map, true));
        $this->assertSame(
            ['mapped_a', 'mapped_b'],
            QueryBuilder::mapExpressionPaths(['$a', '$b'], $map, true),
        );
        $this->assertSame(
            ['$expr' => ['$gt' => ['mapped_a', 5]]],
            QueryBuilder::mapExpressionPaths(['$expr' => ['$gt' => ['$a', 5]]], $map),
        );
        $this->assertSame(
            ['$or' => [['title' => 'x']]],
            QueryBuilder::mapExpressionPaths(['$or' => [['title' => 'x']]], $map),
        );
        $this->assertSame(
            [['$a']],
            QueryBuilder::mapExpressionPaths([['$a']], $map, false),
        );
    }

    /**
     * Test limit builds the `$limit` stage spec.
     *
     * @return void
     */
    public function testLimit(): void
    {
        $this->assertSame(['$limit' => 5], (new QueryBuilder())->limit(5));
    }

    /**
     * Test where() stores raw string conditions verbatim.
     *
     * @return void
     */
    public function testWhereStringCondition(): void
    {
        $builder = new QueryBuilder();
        $builder->where('status = 1');

        $this->assertSame(['status = 1'], $builder->getConditions());
    }

    /**
     * Test where() merges generic expressions through their JSON form.
     *
     * @return void
     */
    public function testWhereGenericExpression(): void
    {
        $expression = new class extends Expression {
            public function sql(ValueBinder $binder): string
            {
                return '{"age":{"$gt":18}}';
            }
        };

        $builder = new QueryBuilder();
        $builder->where($expression);

        $this->assertSame(['age' => ['$gt' => 18]], $builder->getConditions());
    }

    /**
     * Test where() converts 24-hex strings to ObjectId recursively.
     *
     * @return void
     */
    public function testWhereConvertsIdValues(): void
    {
        $builder = new QueryBuilder();
        $builder->where(['_id' => '000000000000000000000001']);

        $conditions = $builder->getConditions();
        $this->assertInstanceOf(ObjectId::class, $conditions['_id']);
        $this->assertSame('000000000000000000000001', (string)$conditions['_id']);

        $builder = new QueryBuilder();
        $builder->where(['_id' => ['$in' => ['000000000000000000000001', 'xyz', 5, ['000000000000000000000002']]]]);

        $conditions = $builder->getConditions();
        $this->assertInstanceOf(ObjectId::class, $conditions['_id']['$in'][0]);
        $this->assertSame('xyz', $conditions['_id']['$in'][1]);
        $this->assertSame(5, $conditions['_id']['$in'][2]);
        $this->assertInstanceOf(ObjectId::class, $conditions['_id']['$in'][3][0]);
    }

    /**
     * Test getConditions() traverses nested expression objects and arrays.
     *
     * @return void
     */
    public function testGetConditionsTraversesNested(): void
    {
        $builder = new QueryBuilder();
        $builder->where(['age' => $builder->greaterThan('age', 18)]);
        $this->assertSame(['age' => ['age' => ['$gt' => 18]]], $builder->getConditions());

        $builder = new QueryBuilder();
        $builder->where(['a' => ['b' => 1]]);
        $this->assertSame(['a' => ['b' => 1]], $builder->getConditions());
    }

    /**
     * Test conditionFields skips numeric keys and empty resolved fields.
     *
     * @return void
     */
    public function testConditionFieldsEdgeCases(): void
    {
        $builder = new QueryBuilder();
        $this->assertSame([], $builder->conditionFields([['a' => 1]]));

        $builder->setFieldResolver(static fn(string $field): string => '');
        $this->assertSame([], $builder->conditionFields(['a' => 1]));
    }

    /**
     * Test elemMatch accepts a QueryExpression for the conditions.
     *
     * @return void
     */
    public function testElemMatchWithQueryExpression(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['addresses' => ['$elemMatch' => ['city' => 'LA']]],
            $builder->elemMatch('addresses', $builder->newExpr(['city' => 'LA']))->getConditions(),
        );
    }

    /**
     * Test parse() compiles top-level AND/OR/NOT groups.
     *
     * @return void
     */
    public function testParseTopLevelGroups(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['$or' => [['a' => 1], ['b' => 2]]],
            $builder->parse(['OR' => [['a' => 1], ['b' => 2]]]),
        );
        $this->assertSame(
            ['$and' => [['a' => 1]]],
            $builder->parse(['AND' => [['a' => 1]]]),
        );
        $this->assertSame(
            ['$nor' => [['a' => 1]]],
            $builder->parse(['NOT' => ['a' => 1]]),
        );
        $this->assertSame(
            ['$or' => [['a' => 1], ['b' => 2]]],
            $builder->parse(['OR' => ['a' => 1, 'b' => 2]]),
        );
    }

    /**
     * Test parse() compiles groups nested inside other groups.
     *
     * @return void
     */
    public function testParseNestedGroups(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['$or' => [['$and' => [['a' => 1]]]]],
            $builder->parse(['OR' => ['AND' => ['a' => 1]]]),
        );
        $this->assertSame(
            ['$or' => [['$nor' => [['a' => 1]]]]],
            $builder->parse(['OR' => ['NOT' => ['a' => 1]]]),
        );
    }

    /**
     * Test parse() recurses into `$`-prefixed keys and resolves `$expr` paths.
     *
     * @return void
     */
    public function testParseDollarKeys(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['$or' => [['a' => 1], ['b' => 2]]],
            $builder->parse(['$or' => [['a' => 1], ['b' => 2]]]),
        );
        $this->assertSame(['$comment' => 'hi'], $builder->parse(['$comment' => 'hi']));

        $builder->setFieldResolver(static function (string $field): string {
            $dot = strpos($field, '.');
            if ($dot === false) {
                return $field;
            }

            return substr($field, $dot + 1);
        });
        $this->assertSame(
            ['$expr' => ['$gt' => ['$user_id', 1], '$and' => ['$x', 2]]],
            $builder->parse(['$expr' => ['$gt' => ['$Author.user_id', 1], '$and' => ['$Author.x', 2]]]),
        );
        $this->assertSame(['$expr' => '$$var'], $builder->parse(['$expr' => '$$var']));
    }

    /**
     * Test parse() merges numeric-keyed fragments and passes scalars through.
     *
     * @return void
     */
    public function testParseNumericKeys(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(['a' => 1, 'raw'], $builder->parse([['a' => 1], 'raw']));
        $this->assertSame(['raw'], $builder->parse([['raw']]));
        $this->assertSame(
            ['a' => ['$gt' => 1, '$lt' => 2]],
            $builder->parse([['a' => ['$gt' => 1]], ['a' => ['$lt' => 2]]]),
        );
        $this->assertSame(['a' => 2], $builder->parse(['a' => 1, ['a' => 2]]));
    }

    /**
     * Test parse() resolves predicates including `$or`-rooted fragments.
     *
     * @return void
     */
    public function testParsePredicateFragments(): void
    {
        $builder = new QueryBuilder();
        $fragment = ['$or' => [['status' => ['$in' => [1, 2]]], ['status' => null]]];

        $this->assertEquals(['$and' => [$fragment]], $builder->parse(['status' => inOrNull([1, 2])]));
        $this->assertEquals(
            ['$or' => [['$and' => [['$and' => [$fragment]]]]]],
            $builder->parse(['OR' => ['AND' => ['status' => inOrNull([1, 2])]]]),
        );
        $this->assertEquals(
            ['$or' => [['a' => 1], ['$or' => [['b' => ['$nin' => [1, 2]]], ['b' => null]]]]],
            $builder->parse(['OR' => ['a' => 1, 'b' => notInOrNull([1, 2])]]),
        );
    }

    /**
     * Test parse() rejects operator keys combined with predicates.
     *
     * @return void
     */
    public function testParsePredicateErrors(): void
    {
        $builder = new QueryBuilder();

        $this->expectException(InvalidArgumentException::class);
        $builder->parse(['age >' => greaterThan(18)]);
    }

    /**
     * Test parse() rejects invalid BETWEEN values.
     *
     * @return void
     */
    public function testParseBetweenInvalid(): void
    {
        $builder = new QueryBuilder();

        $this->expectException(InvalidArgumentException::class);
        $builder->parse(['age between' => [1]]);
    }

    /**
     * Test parseCondition passes raw operators through and builds `$elemMatch`.
     *
     * @return void
     */
    public function testParseRawOperatorAndElemMatch(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(['age' => ['$gt' => 18]], $builder->parse(['age' => ['$gt' => 18]]));
        $this->assertSame(
            ['addresses' => ['$elemMatch' => ['city' => 'LA']]],
            $builder->parse(['addresses' => ['city' => 'LA']]),
        );
        $this->assertSame(['deleted' => 5], $builder->parse(['deleted IS' => 5]));
        $this->assertSame(['tags' => ['a', 'b']], $builder->parse(['tags' => ['a', 'b']]));
    }

    /**
     * Test aggregationCompare covers the remaining operator arms.
     *
     * @return void
     */
    public function testAggregationCompareRemaining(): void
    {
        $compiler = new QueryBuilder();
        $func = new FunctionsBuilder();

        $this->assertSame(
            ['$gte' => ['$$item.age', 18]],
            $compiler->aggregationCompare($func, '$$item.age', 'age >=', 18)->getConditions(),
        );
        $this->assertSame(
            ['$lt' => ['$$item.age', 18]],
            $compiler->aggregationCompare($func, '$$item.age', 'age <', 18)->getConditions(),
        );
        $this->assertSame(
            ['$lte' => ['$$item.age', 18]],
            $compiler->aggregationCompare($func, '$$item.age', 'age <=', 18)->getConditions(),
        );
        $this->assertSame(
            ['$not' => ['$in' => ['$$item._id', [1, 2]]]],
            $compiler->aggregationCompare($func, '$$item._id', '_id NOT IN', [1, 2])->getConditions(),
        );
        $this->assertSame(
            ['$eq' => ['$$item.deleted', null]],
            $compiler->aggregationCompare($func, '$$item.deleted', 'deleted IS', null)->getConditions(),
        );
        $this->assertSame(
            ['$in' => ['$$item._id', [5]]],
            $compiler->aggregationCompare($func, '$$item._id', '_id', comparison('$in', 5))->getConditions(),
        );
        $this->assertSame(
            ['$eq' => ['$$item.tags', []]],
            $compiler->aggregationCompare($func, '$$item.tags', 'tags', [])->getConditions(),
        );
    }

    /**
     * Test aggregationCompare resolves predicate values before compiling.
     *
     * @return void
     */
    public function testAggregationComparePredicates(): void
    {
        $compiler = new QueryBuilder();
        $func = new FunctionsBuilder();
        $hex = '000000000000000000000001';

        $result = $compiler->aggregationCompare($func, '$$item._id', 'author_id', in([$hex]))->getConditions();
        $this->assertSame('$$item._id', $result['$in'][0]);
        $this->assertInstanceOf(ObjectId::class, $result['$in'][1][0]);
        $this->assertSame($hex, (string)$result['$in'][1][0]);

        $result = $compiler
            ->aggregationCompare($func, '$$item._id', 'author_id', equals($hex))
            ->getConditions();
        $this->assertSame('$$item._id', $result['$eq'][0]);
        $this->assertInstanceOf(ObjectId::class, $result['$eq'][1]);

        $this->assertSame(
            ['$gte' => ['$$item.age', 1]],
            $compiler->aggregationCompare($func, '$$item.age', 'age', between(1, 10))->getConditions(),
        );
    }

    /**
     * Test aggregationCompare falls back to `$ne` for non-regex `$not`.
     *
     * @return void
     */
    public function testAggregationCompareNotFallback(): void
    {
        $compiler = new QueryBuilder();
        $func = new FunctionsBuilder();
        $value = comparison('$not', 5);

        $result = $compiler->aggregationCompare($func, '$$item.x', 'x', $value)->getConditions();

        $this->assertSame('$ne', (string)array_key_first($result));
        $this->assertSame('$$item.x', $result['$ne'][0]);
        $this->assertInstanceOf(Predicate::class, $result['$ne'][1]);
    }
}
