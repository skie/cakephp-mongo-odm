<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use Cake\Database\ValueBinder;
use Closure;
use Crustum\Mongo\Database\Expression\ArrayExpression;
use Crustum\Mongo\Database\Expression\BetweenExpression;
use Crustum\Mongo\Database\Expression\ComparisonExpression;
use Crustum\Mongo\Database\Expression\ElementMatchExpression;
use Crustum\Mongo\Database\Expression\ExistsExpression;
use Crustum\Mongo\Database\Expression\Expression;
use Crustum\Mongo\Database\Expression\FunctionExpression;
use Crustum\Mongo\Database\Expression\GeospatialExpression;
use Crustum\Mongo\Database\Expression\InExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\Predicate;
use Crustum\Mongo\Database\Expression\QueryExpression;
use Crustum\Mongo\Database\Expression\RegexExpression;
use Crustum\Mongo\Database\Expression\SliceProjectionExpression;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;

class QueryBuilder
{
    /**
     * The current conditions being built.
     *
     * @var array<int|string, mixed>
     */
    protected array $conditions = [];

    /**
     * Optional field resolver applied to condition field names.
     *
     * The Database layer is alias-agnostic; when set (by the ODM layer), every
     * condition field is passed through this callable so repository aliases
     * (`Alias.field`) become bare Mongo fields before compilation.
     *
     * @var \Closure|null
     */
    protected ?Closure $fieldResolver = null;

    /**
     * Sets the field resolver applied to condition field names.
     *
     * @param \Closure|null $resolver Callable receiving a field name and returning the Mongo field.
     * @return $this
     */
    public function setFieldResolver(?Closure $resolver): static
    {
        $this->fieldResolver = $resolver;

        return $this;
    }

    /**
     * Resolves a condition field name through the configured resolver.
     *
     * @param string $field The raw field name.
     * @return string The resolved Mongo field name.
     */
    public function resolveField(string $field): string
    {
        return $this->fieldResolver instanceof Closure
            ? ($this->fieldResolver)($field)
            : $field;
    }

    /**
     * Merges a parsed fragment into an existing field value.
     *
     * Two array fragments merge their operator keys so sequential
     * conditions on one field never silently drop each other;
     * anything else follows later-wins.
     *
     * @param mixed $existing The accumulated field value.
     * @param mixed $fragment The parsed fragment to merge.
     * @return mixed The merged field value.
     */
    public static function mergeFieldFragment(mixed $existing, mixed $fragment): mixed
    {
        if (is_array($existing) && is_array($fragment)) {
            return array_merge($existing, $fragment);
        }

        return $fragment;
    }

    /**
     * Splits a Cake `where()` key into field name and operator.
     *
     * `age >` splits into `['age', '>']`, `name NOT LIKE` splits into `['name', 'not like']`,
     * `Authors._id IN` splits into `['Authors._id', 'in']`.
     *
     * @param string $key The condition key, optionally with an operator suffix.
     * @return array{0: string, 1: string} Field name and lowercase operator.
     */
    public static function splitConditionKey(string $key): array
    {
        $key = trim($key);
        $parts = explode(' ', $key, 2);
        $operator = isset($parts[1]) ? strtolower(trim($parts[1])) : '=';

        return [$parts[0], $operator];
    }

    /**
     * Returns the field names referenced by a conditions array.
     *
     * Operator suffixes (`>`, `IN`, `LIKE`, …) are stripped. Logical group
     * keys (`OR`, `$and`, …) are skipped. Alias resolution uses
     * {@see setFieldResolver()} when configured.
     *
     * @param array<int|string, mixed> $conditions The conditions.
     * @return list<string>
     */
    public function conditionFields(array $conditions): array
    {
        $fields = [];
        foreach (array_keys($conditions) as $key) {
            if (!is_string($key)) {
                continue;
            }

            if (self::isLogicalKey($key)) {
                continue;
            }

            [$field] = self::splitConditionKey($key);
            $resolved = $this->resolveField($field);
            if ($resolved !== '') {
                $fields[] = $resolved;
            }
        }

        return $fields;
    }

    /**
     * Add conditions to the query
     *
     * String conditions pass through verbatim and are not sanitized. Never
     * build them from user-controlled data (NoSQL-injection surface; prefer
     * the array form with bound values).
     *
     * Expression conditions merge via `getConditions()`, so BSON scalars
     * (`ObjectId`, `UTCDateTime`, …) survive with their types intact instead
     * of degrading through a JSON round-trip.
     *
     * @param \Crustum\Mongo\Database\Expression\Expression|array<string, mixed>|string $conditions The conditions to add
     * @param array<string, mixed>                                                     $values     Array of values to be bound to placeholders
     * @return $this
     */
    public function where(array|string|Expression $conditions, array $values = []): static
    {
        if ($conditions instanceof Expression) {
            if ($conditions instanceof MongoExpressionInterface) {
                $this->conditions = array_merge($this->conditions, $conditions->getConditions());
            } else {
                $this->conditions = array_merge(
                    $this->conditions,
                    json_decode($conditions->sql(new ValueBinder()), true),
                );
            }

            return $this;
        }

        if (is_string($conditions)) {
            $conditions = [$conditions];
        }

        foreach ($conditions as $field => $value) {
            if (is_array($value)) {
                $value = $this->convertIdValues($value);
            } elseif (is_string($value) && strlen($value) === 24 && ctype_xdigit($value)) {
                $value = new ObjectId($value);
            }

            $this->conditions[$field] = $value;
        }

        return $this;
    }

    /**
     * Recursively converts 24-hex string values to ObjectId inside arrays.
     *
     * `IN`/`$in` conditions carry arrays of identifier values; each string that
     * looks like an ObjectId hex is converted so the query matches ObjectId
     * foreign keys in the database.
     *
     * @param array<int|string, mixed> $values The values to convert.
     * @return array<int|string, mixed>
     */
    protected function convertIdValues(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->convertIdValues($value);
            } elseif (is_string($value) && strlen($value) === 24 && ctype_xdigit($value)) {
                $values[$key] = new ObjectId($value);
            }
        }

        return $values;
    }

    /**
     * Returns a new QueryExpression object.
     *
     * @param array<string, mixed> $conditions  Conditions to add to the expression
     * @param string $conjunction The conjunction to use (AND/OR)
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    public function newExpr(array $conditions = [], string $conjunction = '$and'): QueryExpression
    {
        return new QueryExpression($conditions, $conjunction);
    }

    /**
     * Creates a comparison expression.
     *
     * @param string $field    The field name to compare
     * @param mixed  $value    The value to compare against
     * @param string $operator The comparison operator
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function comparison(
        string $field,
        mixed $value,
        string $operator,
    ): ComparisonExpression {
        return new ComparisonExpression($field, $value, $operator);
    }

    /**
     * Creates an IN expression.
     *
     * @param string $field  The field name
     * @param array<int, mixed> $values The values to compare against
     * @return \Crustum\Mongo\Database\Expression\InExpression
     */
    public function in(string $field, array $values): InExpression
    {
        return new InExpression($field, $values);
    }

    /**
     * Creates a BETWEEN expression.
     *
     * @param string $field The field name
     * @param mixed  $from  From value
     * @param mixed  $to    To value
     * @return \Crustum\Mongo\Database\Expression\BetweenExpression
     */
    public function between(string $field, mixed $from, mixed $to): BetweenExpression
    {
        return new BetweenExpression($field, $from, $to);
    }

    /**
     * Creates a regex expression
     *
     * @param string $field   Field name
     * @param string $pattern Regex pattern
     * @param string $options Regex options
     * @return \Crustum\Mongo\Database\Expression\RegexExpression
     */
    public function regex(string $field, string $pattern, string $options = ''): RegexExpression
    {
        return new RegexExpression($field, $pattern, $options);
    }

    /**
     * Creates an exists expression
     *
     * @param string $field  Field name
     * @param bool   $exists Whether the field should exist
     * @return \Crustum\Mongo\Database\Expression\ExistsExpression
     */
    public function exists(string $field, bool $exists = true): ExistsExpression
    {
        return new ExistsExpression($field, $exists);
    }

    /**
     * Creates an elemMatch expression
     *
     * @param string                                             $field      Field name
     * @param \Crustum\Mongo\Database\Expression\QueryExpression|array<string, mixed> $conditions Conditions
     * @return \Crustum\Mongo\Database\Expression\ElementMatchExpression
     */
    public function elemMatch(string $field, array|QueryExpression $conditions): ElementMatchExpression
    {
        if ($conditions instanceof QueryExpression) {
            $conditions = $conditions->getConditions();
        }

        return new ElementMatchExpression($field, $conditions);
    }

    /**
     * Builds a find-projection `$slice` spec for an array field.
     *
     * Unlike {@see \Crustum\Mongo\Database\FunctionsBuilder::slice()}, which
     * builds the aggregation-expression form (`{$slice: [<array>, <pos>, <n>]}`),
     * this is the find-projection form (`{field: {$slice: [skip, limit]}}`)
     * for `options.projection`; the two wire shapes are not interchangeable.
     *
     * @param string $field The array field to slice.
     * @param int $skip The number of elements to skip first.
     * @param int $limit The number of elements to return.
     * @return \Crustum\Mongo\Database\Expression\SliceProjectionExpression The projection spec.
     */
    public function sliceProjection(string $field, int $skip, int $limit): SliceProjectionExpression
    {
        return new SliceProjectionExpression($field, $skip, $limit);
    }

    /**
     * Creates an all expression
     *
     * @param string $field  Field name
     * @param array<string, mixed> $values Values that must all match
     * @return \Crustum\Mongo\Database\Expression\ArrayExpression
     */
    public function all(string $field, array $values): ArrayExpression
    {
        return new ArrayExpression($field, $values, '$all');
    }

    /**
     * Creates a near expression
     *
     * @param string $field     Field name
     * @param float  $longitude Longitude
     * @param float  $latitude  Latitude
     * @param array<string, mixed> $options   Additional options (maxDistance, minDistance)
     * @return \Crustum\Mongo\Database\Expression\GeospatialExpression
     */
    public function near(
        string $field,
        float $longitude,
        float $latitude,
        array $options = [],
    ): GeospatialExpression {
        $geometry = [
            'type' => 'Point',
            'coordinates' => [$longitude, $latitude],
        ];

        return new GeospatialExpression($field, $geometry, '$near', $options);
    }

    /**
     * Creates a geoWithin expression
     *
     * @param string $field   Field name
     * @param array<int, mixed> $polygon Array of [longitude, latitude] points
     * @return \Crustum\Mongo\Database\Expression\GeospatialExpression
     */
    public function geoWithin(string $field, array $polygon): GeospatialExpression
    {
        $geometry = [
            'type' => 'Polygon',
            'coordinates' => [$polygon],
        ];

        return new GeospatialExpression($field, $geometry, '$geoWithin');
    }

    /**
     * Returns an AND query combining multiple conditions
     *
     * @param \Crustum\Mongo\Database\Expression\Expression|array<int, mixed> ...$expressions The expressions to combine
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    public function and(array|Expression ...$expressions): QueryExpression
    {
        return new QueryExpression($expressions, '$and');
    }

    /**
     * Returns an OR query combining multiple conditions
     *
     * @param \Crustum\Mongo\Database\Expression\Expression|array<int, mixed> ...$expressions The expressions to combine
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    public function or(array|Expression ...$expressions): QueryExpression
    {
        return new QueryExpression($expressions, '$or');
    }

    /**
     * Returns a NOR query combining multiple conditions
     *
     * Matches documents where no branch matches (`$nor`).
     *
     * @param \Crustum\Mongo\Database\Expression\Expression|array<int, mixed> ...$expressions The expressions to combine
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    public function nor(array|Expression ...$expressions): QueryExpression
    {
        return new QueryExpression($expressions, '$nor');
    }

    /**
     * Creates a greater than comparison
     *
     * @param string $field The field to compare
     * @param mixed  $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function greaterThan(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$gt');
    }

    /**
     * Creates a less than comparison
     *
     * @param string $field The field to compare
     * @param mixed  $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function lessThan(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$lt');
    }

    /**
     * Creates a greater than or equal comparison
     *
     * @param string $field The field to compare
     * @param mixed  $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function greaterThanOrEquals(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$gte');
    }

    /**
     * Creates a less than or equal comparison
     *
     * @param string $field The field to compare
     * @param mixed  $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function lessThanOrEquals(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$lte');
    }

    /**
     * Creates an equals comparison
     *
     * @param string $field The field to compare
     * @param mixed  $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function equals(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$eq');
    }

    /**
     * Creates a not-equals comparison.
     *
     * @param string $field The field to compare
     * @param mixed $value The value to compare against
     * @return \Crustum\Mongo\Database\Expression\ComparisonExpression
     */
    public function ne(string $field, mixed $value): ComparisonExpression
    {
        return new ComparisonExpression($field, $value, '$ne');
    }

    /**
     * Creates a NOT IN expression.
     *
     * @param string $field The field name
     * @param array<int, mixed> $values The values to exclude
     * @return \Crustum\Mongo\Database\Expression\InExpression
     */
    public function notIn(string $field, array $values): InExpression
    {
        return new InExpression($field, $values, '$nin');
    }

    /**
     * Whether a condition key is a logical group (`OR`, `$and`, …).
     *
     * @param string $key The condition key.
     * @return bool
     */
    public static function isLogicalKey(string $key): bool
    {
        return in_array(strtoupper(ltrim($key, '$')), ['OR', 'AND', 'NOT', 'NOR', 'XOR'], true);
    }

    /**
     * Returns the field resolver applied to condition field names.
     *
     * @return \Closure|null The resolver, if any.
     */
    public function getFieldResolver(): ?Closure
    {
        return $this->fieldResolver;
    }

    /**
     * Classifies a condition key: `expr` (operator context), `group`
     * (recurse with fresh context), `plain` (leave untouched).
     *
     * @param string $key The condition key.
     * @return string
     */
    public static function matchKeyScope(string $key): string
    {
        if ($key === '$expr') {
            return 'expr';
        }

        if (self::isLogicalKey($key) || $key === '$nor' || $key === '$not') {
            return 'group';
        }

        if (str_starts_with($key, '$')) {
            return 'expr';
        }

        return 'plain';
    }

    /**
     * Rewrites `$`-paths in expression positions, leaving plain
     * field conditions (literals) untouched.
     *
     * The mapper receives the bare path and returns its replacement: usually
     * the rewritten `$path`, but value-binding callers may return a bound
     * document value instead.
     *
     * @param mixed $node The conditions fragment.
     * @param \Closure $map Maps a bare path to its replacement.
     * @param bool $inExpr Whether the node is in expression context.
     * @return mixed The rewritten fragment.
     */
    public static function mapExpressionPaths(mixed $node, Closure $map, bool $inExpr = false): mixed
    {
        if (is_array($node)) {
            $mapped = [];
            foreach ($node as $key => $item) {
                if ($inExpr || is_int($key)) {
                    $mapped[$key] = self::mapExpressionPaths($item, $map, $inExpr);
                    continue;
                }

                $scope = self::matchKeyScope($key);
                if ($scope === 'plain') {
                    $mapped[$key] = $item;
                    continue;
                }

                $mapped[$key] = self::mapExpressionPaths($item, $map, $scope === 'expr');
            }

            return $mapped;
        }

        if ($inExpr && is_string($node) && str_starts_with($node, '$') && !str_starts_with($node, '$$')) {
            return $map(substr($node, 1));
        }

        return $node;
    }

    /**
     * Creates a NOT expression
     *
     * @param \Crustum\Mongo\Database\Expression\MongoExpressionInterface|array<string, mixed> $expression The expression to negate
     * @return \Crustum\Mongo\Database\Expression\MongoExpressionInterface
     */
    public function not(array|MongoExpressionInterface $expression): MongoExpressionInterface
    {
        if ($expression instanceof MongoExpressionInterface) {
            $conditions = $expression->getConditions();
        } else {
            $conditions = $expression;
        }

        if (count($conditions) === 1) {
            $field = key($conditions);
            $value = current($conditions);

            return new ComparisonExpression($field, $value, '$ne');
        }

        return new ComparisonExpression('$nor', [$conditions], '$nor');
    }

    /**
     * Parse array conditions into MongoDB query expressions
     *
     * @param array<int|string, mixed> $conditions The conditions to parse
     * @return array<int|string, mixed>
     */
    public function parse(array $conditions): array
    {
        $result = [];
        foreach ($conditions as $key => $value) {
            if (is_string($key) && in_array(strtoupper($key), ['AND', 'OR', 'NOT', 'NOR'], true)) {
                $operator = '$' . strtolower($key);
                if ($operator === '$not') {
                    $result['$nor'] = [is_array($value) ? $this->parse($value) : $value];
                } else {
                    $parsed = [];
                    foreach ((array)$value as $k => $v) {
                        if (is_string($k) && in_array(strtoupper($k), ['AND', 'OR', 'NOT', 'NOR'], true)) {
                            $nestedOp = '$' . strtolower($k);
                            $nestedConditions = [];
                            foreach ((array)$v as $nk => $nv) {
                                if (is_string($nk)) {
                                    [$field] = self::splitConditionKey($nk);
                                    $parsedCondition = $this->parseCondition($nk, $nv);
                                    if ($nv instanceof Predicate && $this->isOrFragment($parsedCondition)) {
                                        $nestedConditions['$and'][] = $parsedCondition;
                                    } else {
                                        $nestedConditions[$this->resolveField($field)] = $parsedCondition;
                                    }
                                }
                            }

                            if ($nestedConditions !== []) {
                                if ($nestedOp === '$not') {
                                    $parsed[] = ['$nor' => [$nestedConditions]];
                                } else {
                                    $parsed[] = [$nestedOp => array_map(
                                        static fn(string $field, mixed $condition): array => [$field => $condition],
                                        array_keys($nestedConditions),
                                        $nestedConditions,
                                    )];
                                }
                            }

                            continue;
                        }

                        if (is_string($k)) {
                            [$field] = self::splitConditionKey($k);
                            $parsedCondition = $this->parseCondition($k, $v);
                            if ($v instanceof Predicate && $this->isOrFragment($parsedCondition)) {
                                $parsed[] = $parsedCondition;
                            } else {
                                $parsed[] = [$this->resolveField($field) => $parsedCondition];
                            }
                        } elseif (is_array($v)) {
                            $parsed[] = $this->parse($v);
                        }
                    }

                    $result[$operator] = $parsed;
                }

                continue;
            }

            if (is_string($key) && str_starts_with($key, '$')) {
                if (is_array($value)) {
                    if (in_array(strtoupper($key), ['$OR', '$AND', '$NOR'], true)) {
                        $result[$key] = array_map(fn(mixed $c): mixed => is_array($c) ? $this->parse($c) : $c, $value);
                    } else {
                        $result[$key] = $this->parseExprValue($value);
                    }
                } else {
                    $result[$key] = $value;
                }

                continue;
            }

            if (is_numeric($key)) {
                if (is_array($value)) {
                    $parsed = $this->parse($value);
                    foreach ($parsed as $parsedKey => $parsedValue) {
                        if (is_int($parsedKey)) {
                            $result[] = $parsedValue;
                        } elseif (
                            !str_starts_with($parsedKey, '$')
                            && array_key_exists($parsedKey, $result)
                        ) {
                            $result[$parsedKey] = self::mergeFieldFragment($result[$parsedKey], $parsedValue);
                        } else {
                            $result[$parsedKey] = $parsedValue;
                        }
                    }
                } else {
                    $result[] = $value;
                }

                continue;
            }

            [$field] = self::splitConditionKey($key);

            $resolvedField = $this->resolveField($field);
            $parsedCondition = $this->parseCondition($key, $value);
            if ($value instanceof Predicate && $this->isOrFragment($parsedCondition)) {
                $result['$and'][] = $parsedCondition;

                continue;
            }

            if (array_key_exists($resolvedField, $result)) {
                $result[$resolvedField] = self::mergeFieldFragment($result[$resolvedField], $parsedCondition);
            } else {
                $result[$resolvedField] = $parsedCondition;
            }
        }

        return $result;
    }

    /**
     * Parses an `$expr`-style value, resolving field-path operands.
     *
     * `$expr` operands are `$field` strings (e.g. `$Author.user_id`). Array
     * values recurse; `$field` strings that carry the repository alias prefix
     * are resolved to bare fields (`$Author.user_id` to `$user_id`).
     *
     * @param mixed $value The `$expr` operand value.
     * @return mixed
     */
    protected function parseExprValue(mixed $value): mixed
    {
        if (is_array($value)) {
            $resolved = [];
            foreach ($value as $k => $v) {
                $resolved[$k] = is_string($k) && str_starts_with($k, '$') && in_array(strtoupper($k), ['$AND', '$OR', '$NOR'], true)
                    ? $this->parseExprValue($v)
                    : $this->parseExprValue($v);
            }

            return $resolved;
        }

        if (is_string($value) && str_starts_with($value, '$')) {
            return '$' . $this->resolveField(substr($value, 1));
        }

        return $value;
    }

    /**
     * Checks whether a parsed predicate fragment is `$or`-rooted.
     *
     * `$or`-rooted fragments (`IN_OR_NULL`, `NOT_IN_OR_NULL`) cannot
     * live under a field key and merge as standalone fragments instead.
     *
     * @param mixed $parsedCondition The parsed condition fragment.
     * @return bool
     */
    private function isOrFragment(mixed $parsedCondition): bool
    {
        return is_array($parsedCondition)
            && count($parsedCondition) === 1
            && array_key_exists('$or', $parsedCondition);
    }

    /**
     * Parses a single condition key/value into a Mongo filter fragment.
     *
     * Predicate values resolve first using the key as the field; combining
     * an operator in the key with a predicate value throws. Plain values
     * support operator suffixes in the key (e.g. `name LIKE`, `age >`,
     * `id IN`, `deleted IS`), mirroring upstream coexistence. Raw BSON
     * operator documents (`['field' => ['$gt' => 1]]`) pass through
     * verbatim as an explicit escape hatch.
     *
     * @param string $key The condition key, optionally with an operator.
     * @param mixed $value The condition value or predicate.
     * @return mixed The compiled Mongo filter fragment.
     */
    protected function parseCondition(string $key, mixed $value): mixed
    {
        if ($value instanceof Predicate) {
            [$field, $operator] = self::splitConditionKey($key);
            if ($operator !== '=') {
                throw new InvalidArgumentException(sprintf(
                    'Condition key `%s` cannot contain an operator when used with a predicate function. '
                    . 'Use the field name as key and let the predicate supply the operator.',
                    $key,
                ));
            }

            $resolved = $value->resolve($this->resolveField($field));
            if (is_array($resolved)) {
                return $this->convertIdValues($resolved);
            }

            if (is_string($resolved) && strlen($resolved) === 24 && ctype_xdigit($resolved)) {
                return new ObjectId($resolved);
            }

            return $resolved;
        }

        [, $operator] = self::splitConditionKey($key);

        if (is_array($value) && is_string(key($value)) && str_starts_with(key($value), '$')) {
            return $value;
        }

        switch ($operator) {
            case '=':
            case 'eq':
                if (is_array($value) && $value !== [] && !array_is_list($value)) {
                    return ['$elemMatch' => $value];
                }

                return $value;
            case 'is':
            default:
                return $value ?? ['$exists' => false];
            case '>':
                return ['$gt' => $value];
            case '>=':
                return ['$gte' => $value];
            case '<':
                return ['$lt' => $value];
            case '<=':
                return ['$lte' => $value];
            case 'between':
                if (!is_array($value) || count($value) !== 2) {
                    throw new InvalidArgumentException('BETWEEN requires an array with exactly 2 values');
                }

                return [
                    '$gte' => $value[0],
                    '$lte' => $value[1],
                ];
            case 'in':
                return ['$in' => (array)$value];
            case 'not in':
                return ['$nin' => (array)$value];
            case 'like':
                return ['$regex' => $this->likeToRegex($value)];
            case 'not like':
                return ['$not' => ['$regex' => $this->likeToRegex($value)]];
            case 'regex':
                return ['$regex' => $value];
            case 'not regex':
                return ['$not' => ['$regex' => $value]];
            case 'is not':
                return $value === null ? ['$exists' => true] : ['$ne' => $value];
            case '!=':
            case '<>':
                return ['$ne' => $value];
        }
    }

    /**
     * Compiles a Cake `where()` key/value into an aggregation comparison.
     *
     * Reuses {@see parseCondition()} so `$filter` / `$expr` conds honor
     * predicate conditions the same way find filters do.
     *
     * @param \Crustum\Mongo\Database\FunctionsBuilder $func The aggregation functions factory.
     * @param string $path The left-hand field path (e.g. `$$item.highlighted`).
     * @param string $key The condition key, optionally with an operator suffix.
     * @param mixed $value The condition value or predicate.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function aggregationCompare(
        FunctionsBuilder $func,
        string $path,
        string $key,
        mixed $value,
    ): FunctionExpression {
        $parsed = $this->parseCondition($key, $value);
        if (!is_array($parsed) || $parsed === []) {
            return $func->eq($path, $parsed);
        }

        $mongoOp = (string)array_key_first($parsed);
        $rhs = $parsed[$mongoOp];

        return match ($mongoOp) {
            '$gt' => $func->gt($path, $rhs),
            '$gte' => $func->gte($path, $rhs),
            '$lt' => $func->lt($path, $rhs),
            '$lte' => $func->lte($path, $rhs),
            '$ne' => $func->ne($path, $rhs),
            '$in' => $func->inArray($path, is_array($rhs) ? array_values($rhs) : [$rhs]),
            '$nin' => $func->not($func->inArray($path, is_array($rhs) ? array_values($rhs) : [$rhs])),
            '$regex' => $func->regexMatch($path, (string)$rhs),
            '$not' => is_array($rhs) && isset($rhs['$regex'])
                ? $func->not($func->regexMatch($path, (string)$rhs['$regex']))
                : $func->ne($path, $value),
            default => $func->eq($path, $value),
        };
    }

    /**
     * Convert SQL LIKE pattern to MongoDB regex.
     *
     * Shared with predicate resolution ({@see Predicate}), which receives
     * SQL patterns while the regex builder expects a pattern.
     *
     * @param string $like The LIKE pattern.
     * @return string
     */
    public static function likePatternToRegex(string $like): string
    {
        $pattern = preg_quote($like, '/');
        $pattern = str_replace(['%', '_'], ['.*', '.'], $pattern);

        return "^{$pattern}$";
    }

    /**
     * Convert SQL LIKE pattern to MongoDB regex
     *
     * @param string $like The LIKE pattern
     * @return string
     */
    protected function likeToRegex(string $like): string
    {
        return self::likePatternToRegex($like);
    }

    /**
     * Converts the expression tree into a plain array
     *
     * @return array<string, mixed> The conditions as a plain array
     */
    public function getConditions(): array
    {
        return $this->traverse($this->conditions);
    }

    /**
     * Recursively traverses the expression tree and converts to arrays
     *
     * @param mixed $conditions The conditions to traverse
     * @return array<string, mixed> The converted conditions
     */
    private function traverse(mixed $conditions): array
    {
        if ($conditions instanceof MongoExpressionInterface) {
            return $conditions->getConditions();
        }

        if (is_array($conditions)) {
            $result = [];
            foreach ($conditions as $key => $value) {
                if ($value instanceof MongoExpressionInterface) {
                    $result[$key] = $value->getConditions();
                } elseif (is_array($value)) {
                    $result[$key] = $this->traverse($value);
                } else {
                    $result[$key] = $value;
                }
            }

            return $result;
        }

        return (array)$conditions;
    }

    /**
     * Creates a limit expression
     *
     * @param int $value The limit value
     * @return array<string, int> The limit expression
     */
    public function limit(int $value): array
    {
        return ['$limit' => $value];
    }
}
