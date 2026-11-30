<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Enum\PredicateOperation;
use Crustum\Mongo\Database\Expression\Predicate;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Error;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use TypeError;

use function Crustum\Mongo\Database\Expression\between;
use function Crustum\Mongo\Database\Expression\comparison;
use function Crustum\Mongo\Database\Expression\equals;
use function Crustum\Mongo\Database\Expression\greaterThan;
use function Crustum\Mongo\Database\Expression\greaterThanOrEquals;
use function Crustum\Mongo\Database\Expression\in;
use function Crustum\Mongo\Database\Expression\inOrNull;
use function Crustum\Mongo\Database\Expression\isDistinctFrom;
use function Crustum\Mongo\Database\Expression\isNotDistinctFrom;
use function Crustum\Mongo\Database\Expression\isNotNull;
use function Crustum\Mongo\Database\Expression\isNull;
use function Crustum\Mongo\Database\Expression\lessThan;
use function Crustum\Mongo\Database\Expression\lessThanOrEquals;
use function Crustum\Mongo\Database\Expression\like;
use function Crustum\Mongo\Database\Expression\notBetween;
use function Crustum\Mongo\Database\Expression\notEquals;
use function Crustum\Mongo\Database\Expression\notIn;
use function Crustum\Mongo\Database\Expression\notInOrNull;
use function Crustum\Mongo\Database\Expression\notLike;

/**
 * Tests the namespaced predicate functions and their BSON resolution.
 *
 * @ported-from \Cake\Test\TestCase\Database\Expression\FunctionsTest
 */
#[CoversClass(Predicate::class)]
#[CoversFunction('Crustum\Mongo\Database\Expression\between')]
#[CoversFunction('Crustum\Mongo\Database\Expression\comparison')]
#[CoversFunction('Crustum\Mongo\Database\Expression\equals')]
#[CoversFunction('Crustum\Mongo\Database\Expression\greaterThan')]
#[CoversFunction('Crustum\Mongo\Database\Expression\greaterThanOrEquals')]
#[CoversFunction('Crustum\Mongo\Database\Expression\in')]
#[CoversFunction('Crustum\Mongo\Database\Expression\inOrNull')]
#[CoversFunction('Crustum\Mongo\Database\Expression\isDistinctFrom')]
#[CoversFunction('Crustum\Mongo\Database\Expression\isNotDistinctFrom')]
#[CoversFunction('Crustum\Mongo\Database\Expression\isNotNull')]
#[CoversFunction('Crustum\Mongo\Database\Expression\isNull')]
#[CoversFunction('Crustum\Mongo\Database\Expression\lessThan')]
#[CoversFunction('Crustum\Mongo\Database\Expression\lessThanOrEquals')]
#[CoversFunction('Crustum\Mongo\Database\Expression\like')]
#[CoversFunction('Crustum\Mongo\Database\Expression\notBetween')]
#[CoversFunction('Crustum\Mongo\Database\Expression\notEquals')]
#[CoversFunction('Crustum\Mongo\Database\Expression\notIn')]
#[CoversFunction('Crustum\Mongo\Database\Expression\notInOrNull')]
#[CoversFunction('Crustum\Mongo\Database\Expression\notLike')]
final class PredicateFunctionsTest extends TestCase
{
    /**
     * Comparison predicates resolve to the matching BSON operator fragment.
     *
     * @return void
     */
    public function testComparisonWireShapes(): void
    {
        $this->assertSame(['$gt' => 21], greaterThan(21)->resolve('age'));
        $this->assertSame(['$gte' => 21], greaterThanOrEquals(21)->resolve('age'));
        $this->assertSame(['$lt' => 21], lessThan(21)->resolve('age'));
        $this->assertSame(['$lte' => 21], lessThanOrEquals(21)->resolve('age'));
        $this->assertSame(21, equals(21)->resolve('age'));
        $this->assertSame(['$ne' => 21], notEquals(21)->resolve('age'));
    }

    /**
     * Null-aware equality maps to the builder null shapes.
     *
     * @return void
     */
    public function testNullAwareEquality(): void
    {
        $this->assertNull(equals(null)->resolve('name'));
        $this->assertSame(['$ne' => null], notEquals(null)->resolve('name'));
        $this->assertNull(isNull()->resolve('name'));
        $this->assertSame(['$ne' => null], isNotNull()->resolve('name'));
    }

    /**
     * Ordered and pattern predicates reject null with a guidance message.
     *
     * @return void
     */
    public function testNullValueRejection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/null-aware predicate/');
        greaterThan(null)->resolve('age');
    }

    /**
     * Membership predicates resolve to `$in`/`$nin` fragments.
     *
     * @return void
     */
    public function testMembershipWireShapes(): void
    {
        $this->assertSame(['$in' => [1, 2]], in([1, 2])->resolve('n'));
        $this->assertSame(['$nin' => [1, 2]], notIn([1, 2])->resolve('n'));
        $this->assertSame(
            ['$or' => [['tags' => ['$in' => ['a']]], ['tags' => null]]],
            inOrNull(['a'])->resolve('tags'),
        );
        $this->assertSame(
            ['$or' => [['tags' => ['$nin' => ['a']]], ['tags' => null]]],
            notInOrNull(['a'])->resolve('tags'),
        );
    }

    /**
     * Range predicates resolve to `$gte`/`$lte` pairs, negated via `$not`.
     *
     * @return void
     */
    public function testRangeWireShapes(): void
    {
        $this->assertSame(
            ['$gte' => 1, '$lte' => 5],
            between(1, 5)->resolve('n'),
        );
        $this->assertSame(
            ['$not' => ['$gte' => 1, '$lte' => 5]],
            notBetween(1, 5)->resolve('n'),
        );
    }

    /**
     * BETWEEN with anything but two endpoints throws with the legacy message.
     *
     * @return void
     */
    public function testBetweenArity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BETWEEN requires an array with exactly 2 values');
        (new Predicate(PredicateOperation::BETWEEN, [1]))->resolve('n');
    }

    /**
     * SQL LIKE patterns convert to anchored MongoDB regex.
     *
     * @return void
     */
    public function testLikeConvertsToRegex(): void
    {
        $resolved = like('%foo_bar%')->resolve('title');
        $this->assertSame('^.*foo.bar.*$', $resolved['$regex']);
        $notResolved = notLike('%foo_bar%')->resolve('title');
        $this->assertSame('^.*foo.bar.*$', $notResolved['$not']['$regex']);
    }

    /**
     * Non-string LIKE patterns fail in conversion, like the legacy
     * string-key path (no invented validation, same TypeError).
     *
     * @return void
     */
    public function testLikeRejectsNonString(): void
    {
        $this->expectException(TypeError::class);
        (new Predicate(PredicateOperation::LIKE, [42]))->resolve('title');
    }

    /**
     * Distinctness predicates map to the `$ne` family, documented.
     *
     * @return void
     */
    public function testDistinctWireShapes(): void
    {
        $this->assertSame(['$ne' => 5], isDistinctFrom(5)->resolve('x'));
        $this->assertSame(5, isNotDistinctFrom(5)->resolve('x'));
    }

    /**
     * Trusted BSON operators resolve verbatim; anything else throws.
     *
     * @return void
     */
    public function testComparisonOperator(): void
    {
        $this->assertSame(['$gte' => 3], comparison('$gte', 3)->resolve('x'));

        try {
            comparison('>=', 3)->resolve('x');
            $this->fail('Expected InvalidArgumentException for a SQL operator.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->assertStringContainsString('trusted BSON operator', $invalidArgumentException->getMessage());
        }
    }

    /**
     * `[]`-suffixed types force the membership shape for equality.
     *
     * @return void
     */
    public function testListTypeForcesMembership(): void
    {
        $this->assertSame(['$in' => [1, 2]], equals([1, 2], 'integer[]')->resolve('n'));
        $this->assertSame(['$nin' => [1, 2]], notEquals([1, 2], 'integer[]')->resolve('n'));
    }

    /**
     * Resolving twice is independent: operands are cloned, not shared.
     *
     * @return void
     */
    public function testResolveDoesNotShareOperands(): void
    {
        $predicate = in([['a' => 1]]);
        $first = $predicate->resolve('tags');
        $first['$in'][0]['a'] = 999;
        $second = $predicate->resolve('tags');
        $this->assertSame([['a' => 1]], $second['$in']);
    }

    /**
     * Non-list membership values are rejected instead of degrading.
     *
     * @return void
     */
    public function testNonListMembershipThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/value list/');
        in(new QueryExpression())->resolve('tags');
    }

    /**
     * Every operation resolves: adding an enum case without a match
     * arm fails here instead of falling through at runtime.
     *
     * @return void
     */
    public function testAllOperationsResolve(): void
    {
        foreach (PredicateOperation::cases() as $operation) {
            $values = match ($operation) {
                PredicateOperation::LIKE,
                PredicateOperation::NOT_LIKE => ['%a%'],
                PredicateOperation::REGEX,
                PredicateOperation::NOT_REGEX => ['^a', 'i'],
                PredicateOperation::IN,
                PredicateOperation::NOT_IN,
                PredicateOperation::IN_OR_NULL,
                PredicateOperation::NOT_IN_OR_NULL => [[1, 2]],
                PredicateOperation::BETWEEN,
                PredicateOperation::NOT_BETWEEN => [1, 2],
                PredicateOperation::IS_NULL,
                PredicateOperation::IS_NOT_NULL => [],
                PredicateOperation::COMPARISON => ['$gt', 1],
                default => [1],
            };
            try {
                (new Predicate($operation, $values))->resolve('field');
            } catch (InvalidArgumentException | Error $e) {
                $this->fail(sprintf(
                    'Operation %s threw: %s',
                    $operation->name,
                    $e->getMessage(),
                ));
            }
        }
        $this->assertNotEmpty(PredicateOperation::cases());
    }
}
