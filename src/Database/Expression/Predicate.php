<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Expression;

use Crustum\Mongo\Database\Enum\PredicateOperation;
use InvalidArgumentException;

/**
 * Defers a predicate until its field and binding type are supplied by a condition array.
 *
 * Mirrors the upstream deferred-predicate shape one-to-one (operation +
 * values + optional type, null-aware equality, `[]`-suffixed type forcing
 * membership, clone-on-resolve) but resolves to a BSON filter fragment
 * instead of a SQL expression: each arm delegates to the matching
 * {@see QueryExpression} builder, so predicate spelling and fluent
 * spelling compile through the same code.
 *
 * Operator keys and predicates do not mix: `['field >' => greaterThan(1)]`
 * throws — the predicate supplies the operator, the key supplies the field.
 *
 * @ported-from \Cake\Database\Expression\Predicate
 */
final readonly class Predicate
{
    /**
     * Creates a reusable description of a supported predicate operation.
     *
     * @param \Crustum\Mongo\Database\Enum\PredicateOperation $operation The predicate operation, rather than a raw operator.
     * @param array<mixed> $values The operands supplied to the operation.
     * @param string|null $type An explicit binding type, overriding the inferred type.
     */
    public function __construct(
        private PredicateOperation $operation,
        private array $values = [],
        private ?string $type = null,
    ) {
    }

    /**
     * Builds the BSON filter fragment for the surrounding field.
     *
     * Returns the value side of the condition (`$gt`-style operator
     * documents, bare values for equality); callers store it under the
     * field key. `$or`-rooted fragments (`IN_OR_NULL`,
     * `NOT_IN_OR_NULL`) are returned as-is for fragment merging.
     *
     * @param string $field The field the predicate applies to.
     * @param string|null $type The type inferred from the surrounding condition array.
     * @return mixed The BSON filter fragment.
     */
    public function resolve(string $field, ?string $type = null): mixed
    {
        $values = array_map($this->cloneValue(...), $this->values);
        $type = $this->type ?? $type;
        $operation = $this->operation;
        if ($operation === PredicateOperation::EQUALS && ($values[0] ?? null) === null) {
            $operation = PredicateOperation::IS_NULL;
        } elseif ($operation === PredicateOperation::NOT_EQUALS && ($values[0] ?? null) === null) {
            $operation = PredicateOperation::IS_NOT_NULL;
        }
        if (
            in_array($operation, [
                PredicateOperation::GREATER_THAN,
                PredicateOperation::GREATER_THAN_OR_EQUALS,
                PredicateOperation::LESS_THAN,
                PredicateOperation::LESS_THAN_OR_EQUALS,
                PredicateOperation::LIKE,
                PredicateOperation::NOT_LIKE,
                PredicateOperation::REGEX,
                PredicateOperation::NOT_REGEX,
            ], true)
            && ($values[0] ?? null) === null
        ) {
            throw new InvalidArgumentException(sprintf(
                'Expression `%s` has invalid `null` value. Use a null-aware predicate such as isNull() or equals().',
                $field,
            ));
        }
        if (
            in_array($operation, [PredicateOperation::EQUALS, PredicateOperation::NOT_EQUALS], true)
            && is_string($type)
            && str_contains($type, '[]')
        ) {
            $operation = $operation === PredicateOperation::EQUALS
                ? PredicateOperation::IN
                : PredicateOperation::NOT_IN;
        }

        if (
            in_array($operation, [PredicateOperation::BETWEEN, PredicateOperation::NOT_BETWEEN], true)
            && count($values) !== 2
        ) {
            throw new InvalidArgumentException('BETWEEN requires an array with exactly 2 values');
        }

        if ($operation === PredicateOperation::COMPARISON) {
            $operator = $values[0] ?? null;
            if (!is_string($operator) || !str_starts_with($operator, '$')) {
                throw new InvalidArgumentException(sprintf(
                    'Expression `%s` has invalid comparison operator. Use a trusted BSON operator such as `$gt`.',
                    $field,
                ));
            }

            return [$operator => $values[1] ?? null];
        }

        $builder = new QueryExpression();
        $expression = match ($operation) {
            PredicateOperation::EQUALS => $builder->equals($field, $values[0] ?? null),
            PredicateOperation::NOT_EQUALS => $builder->notEquals($field, $values[0] ?? null),
            PredicateOperation::GREATER_THAN => $builder->greaterThan($field, $values[0] ?? null),
            PredicateOperation::GREATER_THAN_OR_EQUALS => $builder->greaterThanOrEquals($field, $values[0] ?? null),
            PredicateOperation::LESS_THAN => $builder->lessThan($field, $values[0] ?? null),
            PredicateOperation::LESS_THAN_OR_EQUALS => $builder->lessThanOrEquals($field, $values[0] ?? null),
            PredicateOperation::LIKE,
            PredicateOperation::NOT_LIKE => $this->likeExpression(
                $builder,
                $field,
                $operation,
                $values[0] ?? null,
            ),
            PredicateOperation::REGEX,
            PredicateOperation::NOT_REGEX => $this->regexExpression(
                $builder,
                $field,
                $operation,
                $values[0] ?? null,
                $values[1] ?? '',
            ),
            PredicateOperation::IN => $builder->in($field, $values[0] ?? null),
            PredicateOperation::NOT_IN => $builder->notIn($field, $values[0] ?? null),
            PredicateOperation::IN_OR_NULL => $builder->inOrNull($field, $values[0] ?? null),
            PredicateOperation::NOT_IN_OR_NULL => $builder->notInOrNull($field, $values[0] ?? null),
            PredicateOperation::BETWEEN => $builder->between($field, $values[0] ?? null, $values[1] ?? null),
            PredicateOperation::NOT_BETWEEN => $builder->notBetween($field, $values[0] ?? null, $values[1] ?? null),
            PredicateOperation::IS_NULL => $builder->isNull($field),
            PredicateOperation::IS_NOT_NULL => $builder->isNotNull($field),
            PredicateOperation::IS_DISTINCT_FROM => $builder->isDistinctFrom($field, $values[0] ?? null),
            PredicateOperation::IS_NOT_DISTINCT_FROM => $builder->isNotDistinctFrom($field, $values[0] ?? null),
        };

        $compiled = $expression->getConditions();
        if (count($compiled) === 1 && array_key_exists($field, $compiled)) {
            return $compiled[$field];
        }

        return $compiled;
    }

    /**
     * Builds the LIKE/NOT LIKE expression from a SQL pattern.
     *
     * SQL `LIKE` patterns (`%`, `_`) are converted by the builder, which
     * expects an SQL pattern (see {@see QueryExpression::like()}).
     *
     * @param \Crustum\Mongo\Database\Expression\QueryExpression $builder The expression builder.
     * @param string $field The field the predicate applies to.
     * @param \Crustum\Mongo\Database\Enum\PredicateOperation $operation The LIKE-family operation.
     * @param mixed $value The SQL pattern value.
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    private function likeExpression(
        QueryExpression $builder,
        string $field,
        PredicateOperation $operation,
        mixed $value,
    ): QueryExpression {
        if ($operation === PredicateOperation::LIKE) {
            return $builder->like($field, $value);
        }

        return $builder->notLike($field, $value);
    }

    /**
     * Builds the REGEX/NOT REGEX expression from a raw pattern.
     *
     * The pattern is used verbatim, without `%` / `_` translation
     * (see {@see QueryExpression::regex()}).
     *
     * @param \Crustum\Mongo\Database\Expression\QueryExpression $builder The expression builder.
     * @param string $field The field the predicate applies to.
     * @param \Crustum\Mongo\Database\Enum\PredicateOperation $operation The REGEX-family operation.
     * @param mixed $value The raw regex pattern.
     * @param mixed $options Regex options.
     * @return \Crustum\Mongo\Database\Expression\QueryExpression
     */
    private function regexExpression(
        QueryExpression $builder,
        string $field,
        PredicateOperation $operation,
        mixed $value,
        mixed $options = '',
    ): QueryExpression {
        if ($operation === PredicateOperation::REGEX) {
            return $builder->regex($field, $value, $options);
        }

        return $builder->notRegex($field, $value, $options);
    }

    /**
     * Copies operands so compilation cannot mutate another resolution.
     *
     * @param mixed $value The operand to copy.
     * @return mixed
     */
    private function cloneValue(mixed $value): mixed
    {
        if ($value instanceof MongoExpressionInterface) {
            return clone $value;
        }
        if (is_array($value)) {
            return array_map($this->cloneValue(...), $value);
        }

        return $value;
    }
}
