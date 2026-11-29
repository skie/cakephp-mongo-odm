<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Query;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Expression\OuterRef;
use InvalidArgumentException;

/**
 * Correlated `$lookup` semi-join filters (`whereExists()` family).
 *
 * The subquery is scoped fully before the call; the correlation is an
 * `outerRef()` marker inside its filter. Compiles to a `$lookup` semi-join
 * (`let` + pipeline capped with `$limit: 1`, `$match` on a non-empty temp,
 * `$unset` of the temp): no `$unwind`, no fan-out, no duplicates, nothing
 * added to the result. See plan doc 78 for the full mechanics.
 *
 * @require-extends \Crustum\Mongo\Database\Query\SelectQuery
 */
trait SemiJoinTrait
{
    /**
     * Mongo operators allowed on an `outerRef()` correlation.
     *
     * @var list<string>
     */
    protected const array SEMI_JOIN_OPERATORS = ['$eq', '$gt', '$gte', '$lt', '$lte', '$ne'];

    /**
     * Counter for `$lookup` temp aliases appended by correlated semi-joins.
     *
     * Each `whereExists()` / `whereNotExists()` / `whereInQuery()` /
     * `whereNotInQuery()` call owns its alias (`__exists_<n>`), so chained
     * filters never collide and compiled output stays deterministic.
     *
     * @var int
     */
    protected int $semiJoinCount = 0;

    /**
     * Filters rows to those matching at least one correlated subquery row.
     *
     * The subquery is scoped fully before the call; the correlation is an
     * `outerRef()` marker inside its filter (array spelling
     * `['author_id' => outerRef('_id')]` or fluent
     * `equalFields('author_id', outerRef('_id'))`). Extra subquery
     * conditions use the ordinary `where()` language.
     *
     * The subquery may open with `join()` stages (a leading
     * `$lookup` / `$unwind` / `$match` run) for junction hops such as
     * `BelongsToMany` filtering without duplicates; the correlation key
     * then uses the join alias (`['jt.author_id' => outerRef('_id')]`).
     * Anything else in the subquery pipeline (including nested semi-joins)
     * is rejected loudly.
     *
     * ```php
     * $sub = $orders->find()
     *     ->where(['status' => 'active'])
     *     ->where(['author_id' => outerRef('_id')]);
     * $query->whereExists($sub);
     * ```
     *
     * ```php
     * // BelongsToMany without duplicates: tags linked through the junction.
     * $sub = $tags->find()
     *     ->join(['jt' => 'authors_tags'], fn($q) => $q->where(
     *         fn($exp) => $exp->equalFields('tags._id', 'jt.tag_id'),
     *     ))
     *     ->where(['jt.author_id' => outerRef('_id')]);
     * $query->whereExists($sub);
     * ```
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @return $this
     */
    public function whereExists(SelectQuery $sub): static
    {
        return $this->appendSemiJoin($sub, false, false);
    }

    /**
     * Filters rows to those matching no correlated subquery row.
     *
     * Same machinery as {@see whereExists()}, with the temp-emptiness test
     * flipped.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @return $this
     */
    public function whereNotExists(SelectQuery $sub): static
    {
        return $this->appendSemiJoin($sub, true, false);
    }

    /**
     * Filters rows by single-key membership in a correlated subquery.
     *
     * Thin alias over the {@see whereExists()} machinery asserting the
     * single-equality shape: exactly one `outerRef()` equality and no extra
     * conditions. Anything else throws and names `whereExists()`.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @return $this
     */
    public function whereInQuery(SelectQuery $sub): static
    {
        return $this->appendSemiJoin($sub, false, true);
    }

    /**
     * Filters rows by single-key non-membership in a correlated subquery.
     *
     * Same shape assertion as {@see whereInQuery()}, with the
     * temp-emptiness test flipped.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @return $this
     */
    public function whereNotInQuery(SelectQuery $sub): static
    {
        return $this->appendSemiJoin($sub, true, true);
    }

    /**
     * Appends a correlated `$lookup` semi-join triple for a subquery.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @param bool $negate Whether to match empty temps (`NOT EXISTS` shape).
     * @param bool $singleOnly Whether to assert the single-equality shape (`IN` spelling).
     * @return $this
     */
    protected function appendSemiJoin(SelectQuery $sub, bool $negate, bool $singleOnly): static
    {
        $this->assertSemiJoinable($sub);
        $split = $this->splitCorrelatedFilter($sub->getBuilder()->getFilter());
        $correlated = $split['correlated'];
        $plain = $split['plain'];

        if ($correlated === []) {
            throw new InvalidArgumentException(
                'Correlated subquery has no outer reference. Mark the correlated field with ' .
                "outerRef(), e.g. `->where(['author_id' => outerRef('_id')])`.",
            );
        }

        if (
            $singleOnly
            && (count($correlated) !== 1 || $plain !== [] || $correlated[0]['op'] !== '$eq')
        ) {
            throw new InvalidArgumentException(
                'whereInQuery() expects a single equality correlation and no extra conditions. ' .
                'Use whereExists() for compound or conditional matches.',
            );
        }

        $variables = [];
        $conditions = [];
        foreach ($correlated as $correlation) {
            $outer = $this->getBuilder()->expr()->resolveField($correlation['outer']);
            $variables[$outer] ??= $this->semiJoinVariable($outer, array_values($variables));
            $conditions[] = [$correlation['op'] => ['$' . $correlation['inner'], '$$' . $variables[$outer]]];
        }

        $let = [];
        foreach ($variables as $outer => $variable) {
            $let[$variable] = '$' . $outer;
        }

        $innerPipeline = $this->splitJoinPrefix($sub->getBuilder()->getPipeline())[0];
        if ($plain !== []) {
            $innerPipeline[] = ['$match' => $plain];
        }
        $innerPipeline[] = ['$match' => ['$expr' => count($conditions) === 1 ? $conditions[0] : ['$and' => $conditions]]];
        $innerPipeline[] = ['$limit' => 1];

        $tmp = '__exists_' . $this->semiJoinCount++;
        $this->pipeline([
            ['$lookup' => [
                'from' => $sub->getCollection(),
                'let' => $let,
                'pipeline' => $innerPipeline,
                'as' => $tmp,
            ]],
            ['$match' => [$tmp => $negate ? ['$eq' => []] : ['$ne' => []]]],
            ['$unset' => $tmp],
        ]);
        $this->dirty();

        return $this;
    }

    /**
     * Rejects subqueries the semi-join cannot compile.
     *
     * The subquery is compiled, never executed: its `where()` conditions and
     * a leading run of join stages (`$lookup` / `$unwind` / `$match`, as
     * produced by `join()`) reach the `$lookup` pipeline. Anything else —
     * paging, sorting, grouping, projections, later pipeline stages
     * (including nested semi-joins) — is rejected loudly instead of being
     * silently dropped. Cross-connection input throws and names the userland
     * two-step; the check compares instances, never config, so it stays
     * connection-free.
     *
     * @param \Crustum\Mongo\Database\Query\SelectQuery $sub Correlated subquery.
     * @return void
     */
    protected function assertSemiJoinable(SelectQuery $sub): void
    {
        if ($sub->getCollection() === '') {
            throw new InvalidArgumentException('Correlated subquery must target a collection via from().');
        }

        $builder = $sub->getBuilder();
        if ($builder->getLimit() !== null) {
            throw new InvalidArgumentException(
                'Correlated subquery must not define limit; scope the match with where().',
            );
        }

        if ($builder->getSkip() !== null) {
            throw new InvalidArgumentException(
                'Correlated subquery must not define skip; scope the match with where().',
            );
        }

        if ($builder->getSort() !== []) {
            throw new InvalidArgumentException(
                'Correlated subquery must not define sort; scope the match with where().',
            );
        }

        [$joinPrefix, $rest] = $this->splitJoinPrefix($builder->getPipeline());
        if ($rest !== []) {
            throw new InvalidArgumentException(
                'Correlated subquery must not define pipeline stages other than leading ' .
                'join ($lookup/$unwind/$match) stages; nested semi-joins are not supported.',
            );
        }

        foreach ($joinPrefix as $stage) {
            if (QueryCompiler::containsOuterRef($stage)) {
                throw new InvalidArgumentException(
                    'outerRef() is only supported in the subquery where() filter, not inside join() stages.',
                );
            }
        }

        if (
            $builder->getGroup() !== []
            || $builder->getHaving() !== []
            || $builder->getDistinct() !== []
            || $builder->getProjection() !== []
        ) {
            throw new InvalidArgumentException(
                'Correlated subquery supports where() conditions (plus leading join() stages) only; ' .
                'remove group/having/distinct/select.',
            );
        }

        $outerConnection = $this->getConnection();
        $innerConnection = $sub->getConnection();
        if ($outerConnection !== null && $innerConnection instanceof Connection && $outerConnection !== $innerConnection) {
            throw new InvalidArgumentException(
                'Correlated subquery must share the outer query connection (same database, ' .
                'same transaction). Execute the subquery and filter with whereInList() instead.',
            );
        }
    }

    /**
     * Splits stored pipeline stages into a leading join run and the rest.
     *
     * A leading run of `$lookup` / `$unwind` / `$match` is the join prefix
     * (the same shape `splitPipelineAroundGroup()` treats as pre-`$group`).
     * Anything after it — including our own `$unset`-terminated semi-join
     * triple, which is how nested semi-joins stay rejected — is returned
     * as the remainder.
     *
     * @param array<int, array<int|string, mixed>> $stages The stored pipeline stages.
     * @return array{0: array<int, array<int|string, mixed>>, 1: array<int, array<int|string, mixed>>} The join prefix and the rest.
     */
    protected function splitJoinPrefix(array $stages): array
    {
        $prefix = [];
        foreach ($stages as $stage) {
            $key = array_key_first($stage);
            if (!in_array($key, ['$lookup', '$unwind', '$match'], true)) {
                break;
            }

            $prefix[] = $stage;
        }

        return [$prefix, array_slice($stages, count($prefix))];
    }

    /**
     * Splits a subquery filter into plain conditions and correlations.
     *
     * `OuterRef` values (bare or under a supported comparison operator) are
     * extracted as correlations; everything else stays plain and compiles
     * into a leading `$match` inside the `$lookup` pipeline. Logical groups
     * (`$or` / `$and` / `$nor`) recurse: emptied branches are dropped, and a
     * group left with no branches is dropped as well.
     *
     * @param array<array-key, mixed> $filter The stored subquery filter.
     * @return array{plain: array<array-key, mixed>, correlated: list<array{inner: string, op: string, outer: string}>}
     */
    protected function splitCorrelatedFilter(array $filter): array
    {
        $plain = [];
        $correlated = [];

        foreach ($filter as $key => $value) {
            if (is_string($key) && in_array($key, ['$or', '$and', '$nor'], true)) {
                if (!is_array($value) || !array_is_list($value)) {
                    throw new InvalidArgumentException(
                        sprintf('Correlated subquery has an unsupported `%s` group shape.', $key),
                    );
                }

                $branches = [];
                foreach ($value as $branch) {
                    if (!is_array($branch)) {
                        throw new InvalidArgumentException(
                            sprintf('Correlated subquery has an unsupported `%s` branch shape.', $key),
                        );
                    }

                    $split = $this->splitCorrelatedFilter($branch);
                    $correlated = [...$correlated, ...$split['correlated']];
                    if ($split['plain'] !== []) {
                        $branches[] = $split['plain'];
                    }
                }

                if ($branches !== []) {
                    if (count($branches) === 1 && in_array($key, ['$or', '$and'], true)) {
                        $plain = [...$plain, ...$branches[0]];
                    } else {
                        $plain[$key] = $branches;
                    }
                }

                continue;
            }

            if (!is_string($key)) {
                if (QueryCompiler::containsOuterRef($value)) {
                    throw new InvalidArgumentException(
                        'outerRef() is only supported as a direct field comparison in a correlated subquery.',
                    );
                }

                $plain[$key] = $value;

                continue;
            }

            [$keep, $kept] = $this->extractFieldCorrelation($key, $value, $correlated);
            if ($keep) {
                $plain[$key] = $kept;
            }
        }

        return ['plain' => $plain, 'correlated' => $correlated];
    }

    /**
     * Extracts the correlation from a single field condition.
     *
     * A bare `OuterRef` value is an equality correlation; an operator map
     * holding an `OuterRef` operand splits per operator (correlated operands
     * are extracted, the rest stay plain). Anything else holding a marker
     * throws: the semi-join only supports direct field comparisons.
     *
     * @param string $field The stored (resolved, operator-free) field name.
     * @param mixed $value The stored condition value.
     * @param list<array{inner: string, op: string, outer: string}> $correlated Collected correlations.
     * @return array{0: bool, 1: mixed} Whether a plain remainder stays, and the remainder.
     */
    protected function extractFieldCorrelation(string $field, mixed $value, array &$correlated): array
    {
        if ($value instanceof OuterRef) {
            $correlated[] = ['inner' => $field, 'op' => '$eq', 'outer' => $value->path];

            return [false, null];
        }

        if (is_array($value) && $value !== [] && $this->isOperatorMap($value)) {
            $rest = [];
            foreach ($value as $operator => $operand) {
                if ($operand instanceof OuterRef) {
                    if (!in_array($operator, self::SEMI_JOIN_OPERATORS, true)) {
                        throw new InvalidArgumentException(
                            sprintf(
                                'outerRef() cannot be used with operator `%s` on field `%s`.',
                                (string)$operator,
                                $field,
                            ),
                        );
                    }

                    $correlated[] = ['inner' => $field, 'op' => (string)$operator, 'outer' => $operand->path];

                    continue;
                }

                if (QueryCompiler::containsOuterRef($operand)) {
                    throw new InvalidArgumentException(
                        sprintf(
                            'outerRef() is only supported as a direct field comparison on field `%s`.',
                            $field,
                        ),
                    );
                }

                $rest[$operator] = $operand;
            }

            return $rest === [] ? [false, null] : [true, $rest];
        }

        if (QueryCompiler::containsOuterRef($value)) {
            throw new InvalidArgumentException(
                sprintf(
                    'outerRef() is only supported as a direct field comparison on field `%s`.',
                    $field,
                ),
            );
        }

        return [true, $value];
    }

    /**
     * Checks whether a condition value is an operator map (`$op` keys only).
     *
     * @param array<int|string, mixed> $value The condition value.
     * @return bool Whether every key is a `$`-prefixed operator.
     */
    protected function isOperatorMap(array $value): bool
    {
        foreach ($value as $key => $ignored) {
            if (!is_string($key) || !str_starts_with($key, '$')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Allocates a Mongo-safe `let` variable name for an outer path.
     *
     * Non-identifier characters are underscored, then the shared
     * `source_`-for-`_` rule applies; taken names gain a numeric suffix.
     *
     * @param string $outer The resolved outer path.
     * @param list<string> $taken Already allocated names.
     * @return string The variable name.
     */
    protected function semiJoinVariable(string $outer, array $taken): string
    {
        $base = preg_replace('/[^A-Za-z0-9_]/', '_', $outer);
        if (!is_string($base) || $base === '') {
            $base = 'v';
        }

        $candidate = $this->letVariableName($base);
        $suffix = 2;
        while (in_array($candidate, $taken, true)) {
            $candidate = $this->letVariableName($base) . '_' . $suffix++;
        }

        return $candidate;
    }
}
