<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use function Crustum\Mongo\Database\Expression\comparison;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\in;
use function Crustum\Mongo\Database\Expression\like;
use function Crustum\Mongo\Database\Expression\notEquals;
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
     * Test parse compiles like() and comparison('$regex') the same way find filters do,
     * and rejects operator-bearing keys.
     *
     * @return void
     */
    public function testParseLikeAndRegex(): void
    {
        $builder = new QueryBuilder();

        $this->assertSame(
            ['title' => ['$regex' => '^Title.*$']],
            $builder->parse(['title' => like('Title%')]),
        );
        $this->assertSame(
            ['title' => ['$regex' => '^Title #2$']],
            $builder->parse(['title' => comparison('$regex', '^Title #2$')]),
        );

        foreach (['title LIKE', 'title REGEX', 'age >', 'id IN', 'deleted IS'] as $key) {
            try {
                $builder->parse([$key => 'x']);
                $this->fail(sprintf('Expected InvalidArgumentException for key `%s`.', $key));
            } catch (InvalidArgumentException $invalidArgumentException) {
                $this->assertStringContainsString('no longer supported', $invalidArgumentException->getMessage());
            }
        }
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
}
