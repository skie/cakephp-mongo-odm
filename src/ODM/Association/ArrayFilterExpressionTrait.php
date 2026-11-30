<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM\Association;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Expression\FunctionExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\QueryBuilder;
use Crustum\Mongo\Database\Type\ObjectIdType;

/**
 * Compiles Cake `where()` conditions into `$filter` element expressions.
 *
 * Shared helper for associations that trim an in-document array server-side
 * (`BelongsToMany` junction/target arrays, `Embedded` contain filtering).
 * Group keys (`OR`/`NOT`, default `and()`) recurse; every leaf runs through
 * the Database condition parser, so `$filter` conds honor the same operator
 * surface as find filters (`=`, `>`, `IN`, `LIKE`, …).
 *
 * `XOR` has no aggregation counterpart and falls into `and()` (documented;
 * adding real XOR semantics is out of scope).
 */
trait ArrayFilterExpressionTrait
{
    /**
     * Builds the `$filter` `cond` expression for a conditions array.
     *
     * @param array<int|string, mixed> $conditions Cake `where()` conditions.
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The pipeline builder.
     * @param string $var The item variable prefix (`$$item`).
     * @param list<string> $stripPrefixes Alias prefixes to strip (`Tags.`).
     * @param bool $mapIdToPrimaryKey Whether `id` maps to `_id` and ObjectId-casts.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    protected function buildItemFilter(
        array $conditions,
        AggregationBuilder $builder,
        string $var = '$$item',
        array $stripPrefixes = [],
        bool $mapIdToPrimaryKey = false,
    ): FunctionExpression {
        $func = $builder->func();
        $compiler = new QueryBuilder();
        $parts = [];
        foreach ($conditions as $field => $value) {
            $field = (string)$field;
            if (QueryBuilder::isLogicalKey($field) && is_array($value)) {
                $parts[] = $this->buildItemGroup(
                    strtoupper(ltrim($field, '$')),
                    $value,
                    $builder,
                    $var,
                    $stripPrefixes,
                    $mapIdToPrimaryKey,
                );

                continue;
            }

            $parts[] = $this->buildItemComparison(
                $compiler,
                $func,
                $field,
                $value,
                $var,
                $stripPrefixes,
                $mapIdToPrimaryKey,
            );
        }

        return $parts === [] ? $func->literal(true) : $func->and($parts);
    }

    /**
     * Builds a `$and`/`$or`/`$nor` group expression for nested conditions.
     *
     * @param string $operator The uppercase conjunction name (AND/OR/NOT).
     * @param array<int|string, mixed> $conditions The nested condition group.
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The pipeline builder.
     * @param string $var The item variable prefix (`$$item`).
     * @param list<string> $stripPrefixes Alias prefixes to strip (`Tags.`).
     * @param bool $mapIdToPrimaryKey Whether `id` maps to `_id` and ObjectId-casts.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    protected function buildItemGroup(
        string $operator,
        array $conditions,
        AggregationBuilder $builder,
        string $var,
        array $stripPrefixes,
        bool $mapIdToPrimaryKey,
    ): FunctionExpression {
        $func = $builder->func();
        $compiler = new QueryBuilder();
        $parts = [];
        foreach ($conditions as $field => $value) {
            if (is_int($field) && is_array($value)) {
                $parts[] = $this->buildItemFilter(
                    $value,
                    $builder,
                    $var,
                    $stripPrefixes,
                    $mapIdToPrimaryKey,
                );

                continue;
            }

            $field = (string)$field;
            if (QueryBuilder::isLogicalKey($field) && is_array($value)) {
                $parts[] = $this->buildItemGroup(
                    strtoupper(ltrim($field, '$')),
                    $value,
                    $builder,
                    $var,
                    $stripPrefixes,
                    $mapIdToPrimaryKey,
                );

                continue;
            }

            $parts[] = $this->buildItemComparison(
                $compiler,
                $func,
                $field,
                $value,
                $var,
                $stripPrefixes,
                $mapIdToPrimaryKey,
            );
        }

        return match ($operator) {
            'OR' => $func->or($parts),
            'NOT' => $func->not($func->and($parts)),
            'NOR' => $func->not($func->or($parts)),
            default => $func->and($parts),
        };
    }

    /**
     * Compiles one `$filter` comparison through the Database condition parser.
     *
     * @param \Crustum\Mongo\Database\QueryBuilder $compiler The condition compiler.
     * @param \Crustum\Mongo\Database\FunctionsBuilder $func The aggregation functions factory.
     * @param string $field The condition key, possibly alias-prefixed.
     * @param mixed $value The condition value.
     * @param string $var The item variable prefix (`$$item`).
     * @param list<string> $stripPrefixes Alias prefixes to strip (`Tags.`).
     * @param bool $mapIdToPrimaryKey Whether `id` maps to `_id` and ObjectId-casts.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    protected function buildItemComparison(
        QueryBuilder $compiler,
        FunctionsBuilder $func,
        string $field,
        mixed $value,
        string $var,
        array $stripPrefixes,
        bool $mapIdToPrimaryKey,
    ): FunctionExpression {
        $bareKey = $field;
        foreach ($stripPrefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($bareKey, $prefix)) {
                $bareKey = substr($bareKey, strlen($prefix));

                break;
            }
        }

        [$name] = QueryBuilder::splitConditionKey($bareKey);
        if ($mapIdToPrimaryKey && $name === 'id') {
            $name = '_id';
        }

        if ($mapIdToPrimaryKey && $name === '_id') {
            $value = ObjectIdType::tryFrom($value);
        }

        return $compiler->aggregationCompare($func, $var . '.' . $name, $bareKey, $value);
    }

    /**
     * Converts a compiled finder filter into an `$expr`-style condition expression.
     *
     * Moved verbatim from `BelongsToMany` (pure refactor, quirk preserved):
     * only `AND` groups recurse (a list of nested condition maps); `OR` /
     * `NOT` groups fall through to the raw-`eq` leaf, and `$`-prefixed keys
     * are skipped. Unifying this on `buildItemFilter()` semantics is a
     * behavior change and out of scope.
     *
     * @param array<string, mixed> $filter The Mongo filter.
     * @param string $var The item variable prefix (`$$item`).
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The pipeline builder.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    protected function finderFilterExpression(
        array $filter,
        string $var,
        AggregationBuilder $builder,
    ): FunctionExpression {
        $func = $builder->func();
        $expr = [];
        foreach ($filter as $field => $value) {
            if (QueryBuilder::isLogicalKey((string)$field) && strtoupper(ltrim((string)$field, '$')) === 'AND' && is_array($value)) {
                foreach ($value as $nested) {
                    if (is_array($nested)) {
                        $expr[] = $this->finderFilterExpression($nested, $var, $builder);
                    }
                }

                continue;
            }

            if (str_starts_with((string)$field, '$')) {
                continue;
            }

            $expr[] = $func->eq($var . '.' . $field, $value);
        }

        return $expr === [] ? $func->literal(true) : $func->and($expr);
    }
}
