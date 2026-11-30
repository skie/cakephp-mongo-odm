<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Expression;

use Cake\Database\ExpressionInterface;
use Closure;
use Countable;
use Crustum\Mongo\Database\QueryBuilder;
use InvalidArgumentException;
use Override;

/**
 * Represents a MongoDB query expression. Internally it stores a tree of
 * conditions that compile to a MongoDB query document. Conditions are joined
 * with a conjunction (`$and` or `$or`).
 *
 * The public surface mirrors `Cake\Database\Expression\QueryExpression` so
 * callers get the same fluent API (`eq`, `gt`, `in`, `between`, …) while each
 * method builds a Mongo expression object.
 *
 * @inspired-by \Cake\Database\Expression\QueryExpression
 */
class QueryExpression extends AbstractExpression implements Countable
{
    /**
     * The conjunction used to join conditions (`$and` or `$or`)
     *
     * @var string
     */
    protected string $conjunction = '$and';

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|array<int|string, mixed> $conditions Initial conditions
     * @param string $conjunction Conjunction operator ('$and' or '$or')
     */
    public function __construct(array|MongoExpressionInterface $conditions = [], string $conjunction = '$and')
    {
        $this->conjunction = $conjunction;
        $this->conditions = [
            $this->conjunction => [],
        ];

        if ($conditions !== []) {
            $this->add($conditions);
        }
    }

    /**
     * Changes the conjunction for the conditions at this level of the expression tree.
     *
     * Already-stored conditions move under the new conjunction: the
     * conjunction only decides how the level's conditions are joined, so
     * switching it must never orphan (and silently drop) them.
     *
     * @param string $conjunction Value to be used for joining conditions
     * @return $this
     */
    public function setConjunction(string $conjunction): static
    {
        if ($conjunction !== $this->conjunction) {
            $existing = [];
            foreach ($this->conditions as $conds) {
                foreach ($conds as $condition) {
                    $existing[] = $condition;
                }
            }

            $this->conditions = [$conjunction => $existing];
            $this->conjunction = $conjunction;
        }

        return $this;
    }

    /**
     * Gets the currently configured conjunction for the conditions at this level of the expression tree.
     *
     * @return string
     */
    public function getConjunction(): string
    {
        return $this->conjunction;
    }

    /**
     * Add conditions to the expression
     *
     * Mixed arrays (field pairs plus standalone list fragments, as
     * produced by null-tolerant predicates) are split into separate
     * items so every stored condition stays field-keyed.
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|array<int|string, mixed> $conditions Conditions to add
     * @return $this
     */
    public function add(array|MongoExpressionInterface $conditions): static
    {
        if ($conditions instanceof MongoExpressionInterface) {
            $this->conditions[$this->conjunction][] = $conditions;

            return $this;
        }

        $conditions = self::resolvePredicates($conditions);

        if (array_is_list($conditions)) {
            foreach ($conditions as $condition) {
                if ($condition instanceof MongoExpressionInterface || is_array($condition)) {
                    $this->add($condition);
                }
            }

            return $this;
        }

        foreach ($conditions as $key => $value) {
            if (is_int($key)) {
                foreach ($conditions as $splitKey => $splitValue) {
                    $this->add(is_int($splitKey) ? [$splitValue] : [$splitKey => $splitValue]);
                }

                return $this;
            }
        }

        $this->conditions[$this->conjunction][] = $conditions;

        return $this;
    }

    /**
     * Adds a new condition in the form "field = value".
     *
     * @param string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function equals(string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$eq'));
    }

    /**
     * Adds a field-to-field comparison (`leftField = rightField`).
     *
     * Compiles to `$expr` (`{$expr: {$eq: ['$leftField', '$rightField']}}`),
     * the Mongo analog of cake's `equalFields` for SQL join conditions.
     *
     * Exactly one side may be an `outerRef()` marker: the marker is the
     * outer row, the plain side is the inner field. That form stores the
     * canonical correlated shape (`[$innerField => $outerRef]`), the same
     * shape the array spelling (`['author_id' => outerRef('_id')]`)
     * produces, so both spellings compile through one path.
     *
     * @param \Crustum\Mongo\Database\Expression\OuterRef|string $leftField The left field name or outer reference.
     * @param \Crustum\Mongo\Database\Expression\OuterRef|string $rightField The right field name or outer reference.
     * @return $this
     */
    public function equalFields(string|OuterRef $leftField, string|OuterRef $rightField): static
    {
        if ($leftField instanceof OuterRef && $rightField instanceof OuterRef) {
            throw new InvalidArgumentException(
                'equalFields() accepts at most one outerRef() side; the other side must be an inner field name.',
            );
        }

        if ($leftField instanceof OuterRef || $rightField instanceof OuterRef) {
            $outer = $leftField instanceof OuterRef ? $leftField : $rightField;
            $inner = $leftField instanceof OuterRef ? $rightField : $leftField;

            return $this->add([$inner => $outer]);
        }

        return $this->add(new ComparisonExpression(
            new IdentifierExpression($leftField),
            new IdentifierExpression($rightField),
            '$eq',
        ));
    }

    /**
     * Adds a new condition in the form "field != value".
     *
     * @param string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function notEquals(string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$ne'));
    }

    /**
     * Adds a new condition in the form "field > value".
     *
     * @param string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function greaterThan(ExpressionInterface|string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$gt'));
    }

    /**
     * Adds a new condition in the form "field >= value".
     *
     * @param \Cake\Database\ExpressionInterface|\Crustum\Mongo\Database\Expression\IdentifierExpression|string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function greaterThanOrEquals(ExpressionInterface|string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$gte'));
    }

    /**
     * Adds a new condition in the form "field < value".
     *
     * @param \Cake\Database\ExpressionInterface|\Crustum\Mongo\Database\Expression\IdentifierExpression|string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function lessThan(ExpressionInterface|string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$lt'));
    }

    /**
     * Adds a new condition in the form "field <= value".
     *
     * @param \Cake\Database\ExpressionInterface|\Crustum\Mongo\Database\Expression\IdentifierExpression|string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function lessThanOrEquals(ExpressionInterface|string|IdentifierExpression $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$lte'));
    }

    /**
     * Adds a new condition in the form "field IS DISTINCT FROM value".
     *
     * Null-safe inequality (`$ne` semantics, documented).
     *
     * @param string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function isDistinctFrom(string $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$ne'));
    }

    /**
     * Adds a new condition in the form "field IS NOT DISTINCT FROM value".
     *
     * Null-safe equality (bare equality, documented).
     *
     * @param string $field Field to compare
     * @param mixed $value The value to compare against
     * @return $this
     */
    public function isNotDistinctFrom(string $field, mixed $value): static
    {
        return $this->add(new ComparisonExpression($field, $value, '$eq'));
    }

    /**
     * Adds a new condition in the form "field IS NULL".
     *
     * @param string $field Field to test for null
     * @return $this
     */
    public function isNull(string $field): static
    {
        return $this->add(new ComparisonExpression($field, null, '$eq'));
    }

    /**
     * Adds a new condition in the form "field IS NOT NULL".
     *
     * @param string $field Field to test for not null
     * @return $this
     */
    public function isNotNull(string $field): static
    {
        return $this->add(new ComparisonExpression($field, null, '$ne'));
    }

    /**
     * Adds a new condition in the form "field LIKE value".
     *
     * SQL `LIKE` semantics: `%` and `_` wildcards are translated to regex.
     * For a verbatim regex use `regex()`.
     *
     * @param string $field Field to compare
     * @param string $pattern SQL LIKE pattern (`%` / `_` wildcards)
     * @param string $options Regex options
     * @return $this
     */
    public function like(string $field, string $pattern, string $options = ''): static
    {
        $regex = QueryBuilder::likePatternToRegex($pattern);

        return $this->add(new RegexExpression($field, $regex, $options));
    }

    /**
     * Adds a new condition in the form "field NOT LIKE value".
     *
     * SQL `LIKE` semantics: `%` and `_` wildcards are translated to regex.
     * For a verbatim regex use `notRegex()`.
     *
     * @param string $field Field to compare
     * @param string $pattern SQL LIKE pattern (`%` / `_` wildcards)
     * @param string $options Regex options
     * @return $this
     */
    public function notLike(string $field, string $pattern, string $options = ''): static
    {
        $regex = new RegexExpression($field, QueryBuilder::likePatternToRegex($pattern), $options);
        $compiled = $regex->getConditions();

        return $this->add([$field => ['$not' => $compiled[$field]]]);
    }

    /**
     * Adds a new condition using a verbatim regex pattern.
     *
     * No `%` / `_` translation is applied. For SQL `LIKE` semantics use `like()`.
     *
     * @param string $field Field to compare
     * @param string $pattern Raw regex pattern
     * @param string $options Regex options
     * @return $this
     */
    public function regex(string $field, string $pattern, string $options = ''): static
    {
        return $this->add(new RegexExpression($field, $pattern, $options));
    }

    /**
     * Adds a negated verbatim regex condition.
     *
     * No `%` / `_` translation is applied. For SQL `NOT LIKE` semantics use `notLike()`.
     *
     * @param string $field Field to compare
     * @param string $pattern Raw regex pattern
     * @param string $options Regex options
     * @return $this
     */
    public function notRegex(string $field, string $pattern, string $options = ''): static
    {
        $regex = new RegexExpression($field, $pattern, $options);
        $compiled = $regex->getConditions();

        return $this->add([$field => ['$not' => $compiled[$field]]]);
    }

    /**
     * Adds a new condition in the form "field IN (value1, value2)".
     *
     * Expression values pass through for the BSON layer to handle;
     * everything else is wrapped as a value list, mirroring the
     * upstream membership semantics.
     *
     * @param string $field Field to compare
     * @param mixed $values The membership values
     * @return $this
     */
    public function in(string $field, mixed $values): static
    {
        $values = $values instanceof MongoExpressionInterface ? $values : (array)$values;

        return $this->add(new InExpression($field, $values));
    }

    /**
     * Adds a tuple membership condition.
     *
     * Single-field tuples compile to `$in`. Composite tuples compile to `$or`
     * of compound equality objects.
     *
     * @param list<string> $fields Field names.
     * @param list<list<mixed>> $tuples Tuple rows aligned with `$fields`.
     * @return $this
     */
    public function tupleIn(array $fields, array $tuples): static
    {
        return $this->add(new TupleInExpression($fields, $tuples));
    }

    /**
     * Adds a new condition in the form "field NOT IN (value1, value2)".
     *
     * Expression values pass through for the BSON layer to handle;
     * everything else is wrapped as a value list, mirroring the
     * upstream membership semantics.
     *
     * @param string $field Field to compare
     * @param mixed $values The values to exclude
     * @return $this
     */
    public function notIn(string $field, mixed $values): static
    {
        $values = $values instanceof MongoExpressionInterface ? $values : (array)$values;

        return $this->add(new InExpression($field, $values, '$nin'));
    }

    /**
     * Adds a new condition matching a value list or a null field.
     *
     * Membership values flow through `in()` so unrepresentable
     * inputs fail the same way; the `$or` shape mirrors the
     * upstream null-tolerant membership.
     *
     * @param string $field Field to compare
     * @param mixed $values The membership values
     * @return $this
     */
    public function inOrNull(string $field, mixed $values): static
    {
        $probe = new static();
        $in = $probe->in($field, $values)->getConditions();
        $null = $probe->isNull($field)->getConditions();

        return $this->add(['$or' => [$in, $null]]);
    }

    /**
     * Adds a new condition excluding a value list or matching a null field.
     *
     * Membership values flow through `notIn()` so unrepresentable
     * inputs fail the same way; the `$or` shape mirrors the
     * upstream null-tolerant membership.
     *
     * @param string $field Field to compare
     * @param mixed $values The values to exclude
     * @return $this
     */
    public function notInOrNull(string $field, mixed $values): static
    {
        $probe = new static();
        $notIn = $probe->notIn($field, $values)->getConditions();
        $null = $probe->isNull($field)->getConditions();

        return $this->add(['$or' => [$notIn, $null]]);
    }

    /**
     * Adds a new condition in the form "field BETWEEN from AND to".
     *
     * @param string $field Field to compare
     * @param mixed $from The initial value of the range
     * @param mixed $to The ending value of the range
     * @return $this
     */
    public function between(string $field, mixed $from, mixed $to): static
    {
        return $this->add(new BetweenExpression($field, $from, $to));
    }

    /**
     * Adds a new condition in the form "field NOT BETWEEN from AND to".
     *
     * @param string $field Field to compare
     * @param mixed $from The initial value of the range
     * @param mixed $to The ending value of the range
     * @return $this
     */
    public function notBetween(string $field, mixed $from, mixed $to): static
    {
        return $this->add(new BetweenExpression($field, $from, $to, true));
    }

    /**
     * Adds a new condition in the form "field EXISTS".
     *
     * @param string $field Field to test for existence
     * @return $this
     */
    public function exists(string $field): static
    {
        return $this->add(new ExistsExpression($field, true));
    }

    /**
     * Adds a new condition in the form "field NOT EXISTS".
     *
     * @param string $field Field to test for existence
     * @return $this
     */
    public function notExists(string $field): static
    {
        return $this->add(new ExistsExpression($field, false));
    }

    /**
     * Returns a new QueryExpression object containing all the conditions passed
     * and set up the conjunction to be "$and"
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|\Closure|array<int|string, mixed> $conditions Conditions to be joined with AND
     * @return static
     */
    public function and(Closure|array|MongoExpressionInterface $conditions): static
    {
        if ($conditions instanceof Closure) {
            return $conditions(new static([], '$and'));
        }

        return new static($conditions, '$and');
    }

    /**
     * Returns a new QueryExpression object containing all the conditions passed
     * and set up the conjunction to be "$or"
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|\Closure|array<int|string, mixed> $conditions Conditions to be joined with OR
     * @return static
     */
    public function or(Closure|array|MongoExpressionInterface $conditions): static
    {
        if ($conditions instanceof Closure) {
            return $conditions(new static([], '$or'));
        }

        return new static($conditions, '$or');
    }

    /**
     * Returns a new QueryExpression object containing all the conditions passed
     * and set up the conjunction to be "$nor"
     *
     * Matches documents where no branch matches.
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|\Closure|array<int|string, mixed> $conditions Conditions to be joined with NOR
     * @return static
     */
    public function nor(Closure|array|MongoExpressionInterface $conditions): static
    {
        if ($conditions instanceof Closure) {
            return $conditions(new static([], '$nor'));
        }

        return new static($conditions, '$nor');
    }

    /**
     * Adds a new set of conditions to this level of the tree and negates the
     * final result by wrapping them in `$nor`.
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|\Closure|array<string, mixed> $conditions Conditions to be added and negated
     * @return $this
     */
    public function not(Closure|array|MongoExpressionInterface $conditions): static
    {
        if ($conditions instanceof Closure) {
            $conditions = $conditions(new static());
        }

        if ($conditions instanceof MongoExpressionInterface) {
            $conditions = $conditions->getConditions();
        }

        return $this->add(['$nor' => [$conditions]]);
    }

    /**
     * Returns the number of internal conditions that are stored in this expression.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->conditions[$this->conjunction]);
    }

    /**
     * Resolves deferred predicates inside a condition array.
     *
     * Predicate values resolve against their field key before storage so
     * compiled output never carries unresolved predicate objects. `$or`
     * -rooted fragments merge as standalone list items; anything else
     * stays under its field key. Combining an operator in the key with
     * a predicate value throws; plain operator-bearing keys pass
     * through for the condition parser to interpret.
     *
     * @param array<int|string, mixed> $conditions Conditions to resolve.
     * @return array<int|string, mixed>
     */
    private static function resolvePredicates(array $conditions): array
    {
        foreach ($conditions as $key => $value) {
            if ($value instanceof Predicate) {
                if (!is_string($key)) {
                    throw new InvalidArgumentException(
                        'Predicate conditions require a field key.',
                    );
                }
                [$field, $operator] = QueryBuilder::splitConditionKey($key);
                if ($operator !== '=') {
                    throw new InvalidArgumentException(sprintf(
                        'Condition key `%s` cannot contain an operator when used with a predicate function. '
                        . 'Use the field name as key and let the predicate supply the operator.',
                        $key,
                    ));
                }
                $resolved = $value->resolve($field);
                if (
                    is_array($resolved)
                    && count($resolved) === 1
                    && array_key_exists('$or', $resolved)
                ) {
                    unset($conditions[$key]);
                    $conditions[] = $resolved;
                } else {
                    $conditions[$key] = $resolved;
                }
            } elseif (is_array($value)) {
                $conditions[$key] = self::resolvePredicates($value);
            }
        }

        return $conditions;
    }

    /**
     * Traverse the expression tree
     *
     * @param \Closure $callback Callback function
     * @return $this
     */
    #[Override]
    public function traverse(Closure $callback): static
    {
        $callback($this);

        foreach ($this->conditions[$this->conjunction] as $condition) {
            if ($condition instanceof MongoExpressionInterface) {
                $condition->traverse($callback);
            } else {
                $callback($condition);
            }
        }

        return $this;
    }

    /**
     * Executes a callback for each of the parts that form this expression.
     *
     * The callback is required to return a value with which the currently
     * visited part will be replaced. If the callback returns null then
     * the part will be discarded completely from this expression.
     *
     * @param \Closure $callback The callback to run for each part
     * @return $this
     */
    public function iterateParts(Closure $callback): static
    {
        $parts = [];
        foreach ($this->conditions[$this->conjunction] as $k => $c) {
            $key = &$k;
            $part = $callback($c, $key);
            if ($part !== null) {
                $parts[$key] = $part;
            }
        }

        $this->conditions[$this->conjunction] = $parts;

        return $this;
    }

    /**
     * Returns true if this expression contains any other nested
     * MongoExpressionInterface objects
     *
     * @return bool
     */
    public function hasNestedExpression(): bool
    {
        foreach ($this->conditions[$this->conjunction] as $c) {
            if ($c instanceof MongoExpressionInterface) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compile the conditions to MongoDB query format
     *
     * @return array<int, array<string, mixed>>
     */
    protected function compile(): array
    {
        $result = [];
        foreach ($this->conditions[$this->conjunction] as $condition) {
            if ($condition instanceof MongoExpressionInterface) {
                $result[] = $condition->getConditions();
            } else {
                $result[] = $condition;
            }
        }

        return $result;
    }

    /**
     * Get the compiled conditions.
     *
     * Same-field operator fragments merge their operator keys so
     * sequential conditions on one field never silently drop each
     * other; anything else follows later-wins. Numeric keys preserve
     * list fragments (standalone `$or` merges, raw values).
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function getConditions(): array
    {
        $result = $this->compile();

        if ($result === []) {
            return [];
        }

        if ($this->conjunction === '$or' || $this->conjunction === '$nor') {
            return [$this->conjunction => $result];
        }

        if (count($result) === 1) {
            return reset($result);
        }

        $merged = [];
        foreach ($result as $condition) {
            foreach ($condition as $key => $value) {
                if (
                    !str_starts_with($key, '$')
                    && array_key_exists($key, $merged)
                    && is_array($merged[$key])
                    && is_array($value)
                ) {
                    $merged[$key] = array_merge($merged[$key], $value);
                } else {
                    $merged[$key] = $value;
                }
            }
        }

        return $merged;
    }

    /**
     * Clone this object and its subtree of expressions.
     */
    public function __clone()
    {
        foreach ($this->conditions as $conjunction => $conditions) {
            foreach ($conditions as $i => $condition) {
                if ($condition instanceof MongoExpressionInterface) {
                    $this->conditions[$conjunction][$i] = clone $condition;
                }
            }
        }
    }
}
