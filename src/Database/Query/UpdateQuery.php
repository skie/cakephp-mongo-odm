<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Query;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\UpdateOperatorExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use Crustum\Mongo\Database\Update\UpdateBuilder;
use Crustum\Mongo\Database\UpdateFunctionsBuilder;
use InvalidArgumentException;
use Override;

/**
 * Update query for MongoDB updateMany operations.
 *
 * `execute()` returns the number of modified documents.
 *
 * @rewritten-from \Cake\Database\Query\UpdateQuery
 */
class UpdateQuery extends Query
{
    /**
     * The update document builder.
     *
     * All operator assignments (`$set`, `$inc`, …) are accumulated here so
     * the query and hand-rolled `updateMany` call sites share one source of
     * truth instead of two parallel implementations.
     *
     * @var \Crustum\Mongo\Database\Update\UpdateBuilder
     */
    protected UpdateBuilder $updates;

    /**
     * `$currentDate` assignments kept in raw form.
     *
     * Known divergence: the pinned shape is `{field: 'date'|'timestamp'}`,
     * while `UpdateBuilder::currentDate()` normalizes to
     * `{field: ['$type' => ...]}`. The raw shape is preserved verbatim until
     * the divergence is decided (see doc 56).
     *
     * @var array<string, string|null>
     */
    protected array $currentDateAssignments = [];

    /**
     * Whether the update is executed with `upsert: true`.
     *
     * @var bool
     */
    protected bool $upsert = false;

    /**
     * Whether the update compiles to aggregation-pipeline form.
     *
     * Enabled only by {@see pipeline()}: aggregation expressions are valid
     * solely inside a pipeline update, never inside operator assignments.
     *
     * @var bool
     */
    protected bool $pipeline = false;

    /**
     * Aggregation-pipeline stages used as the update.
     *
     * @var list<array<string, mixed>>
     */
    protected array $stages = [];

    /**
     * @var \Crustum\Mongo\Database\UpdateFunctionsBuilder|null
     */
    protected ?UpdateFunctionsBuilder $updateFunctionsBuilder = null;

    /**
     * Constructor.
     *
     * @param \Crustum\Mongo\Database\Connection|null $connection The connection to execute on.
     * @param string $collection The target collection name.
     */
    public function __construct(?Connection $connection = null, string $collection = '')
    {
        parent::__construct($connection, $collection);
        $this->updates = new UpdateBuilder();
    }

    /**
     * Deep-clones the query so the clone owns an independent update builder.
     */
    #[Override]
    public function __clone()
    {
        parent::__clone();
        $this->updates = clone $this->updates;
    }

    /**
     * Returns a builder for Mongo update operator expressions.
     *
     * On update queries, `func()` returns {@see UpdateFunctionsBuilder} (extends
     * {@see FunctionsBuilder}) so `set(['field' => $query->func()->inc()])` works.
     * Use {@see Query::expr()} for filter conditions.
     *
     * @return \Crustum\Mongo\Database\UpdateFunctionsBuilder
     */
    #[Override]
    public function func(): FunctionsBuilder
    {
        return $this->updateFunctionsBuilder ??= new UpdateFunctionsBuilder();
    }

    /**
     * Sets the target collection to update.
     *
     * @param string|null $collection The collection name.
     * @return $this
     */
    public function update(?string $collection = null): static
    {
        if ($collection !== null) {
            $this->collection = $collection;
        }

        return $this;
    }

    /**
     * Adds a `$set` assignment.
     *
     * @param array<string, mixed>|string $field Field name or map of field => value.
     * @param mixed $value The value (when `$field` is a single name).
     * @return $this
     */
    public function set(array|string $field, mixed $value = null): static
    {
        if (is_array($field)) {
            $set = [];
            foreach ($field as $key => $item) {
                if ($item instanceof UpdateOperatorExpression) {
                    $this->applyUpdateOperator($key, $item);

                    continue;
                }

                $set[$key] = $item;
            }

            if ($set !== []) {
                $this->updates->set($set);
            }
        } elseif ($value instanceof UpdateOperatorExpression) {
            $this->applyUpdateOperator($field, $value);
        } else {
            $this->updates->set([$field => $value]);
        }

        $this->dirty();

        return $this;
    }

    /**
     * Sets the update to aggregation-pipeline form.
     *
     * Pipeline stages are the aggregation language, so stage values may hold
     * aggregation expressions (`FunctionExpression`, for example
     * `func()->cond()`); they are compiled to operator documents when the
     * query compiles, mirroring `Aggregation\Stage\Set::field()`. Cannot be
     * combined with operator assignments (`set()`, `increment()`, …) or
     * `$setOnInsert`.
     *
     * @param list<array<string, mixed>> $stages Pipeline stages used as the update.
     * @return $this
     */
    public function pipeline(array $stages): static
    {
        foreach ($stages as $stage) {
            $this->stages[] = $stage;
        }

        $this->pipeline = $this->stages !== [];
        $this->dirty();

        return $this;
    }

    /**
     * Routes an {@see UpdateOperatorExpression} to the matching update method.
     *
     * @param string $field Document field path.
     * @param \Crustum\Mongo\Database\Expression\UpdateOperatorExpression $expression Update operator expression.
     * @return void
     */
    protected function applyUpdateOperator(string $field, UpdateOperatorExpression $expression): void
    {
        match ($expression->getOperator()) {
            '$inc' => $this->increment([$field => $expression->getAmount()]),
            '$mul' => $this->multiply([$field => $expression->getAmount()]),
            default => throw new InvalidArgumentException(sprintf(
                'Unsupported update operator `%s` in set().',
                $expression->getOperator(),
            )),
        };
    }

    /**
     * Adds a `$unset` for the given field(s).
     *
     * @param array<string>|string $field Field name or list of fields.
     * @return $this
     */
    public function unset(array|string $field): static
    {
        $this->updates->unset(is_array($field) ? $field : [$field]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$inc` for the given field(s).
     *
     * @param array<string, int|float>|string $field Field name or map of field => amount.
     * @param float|int $amount The increment amount (when `$field` is a single name).
     * @return $this
     */
    public function increment(array|string $field, int|float $amount = 1): static
    {
        $this->updates->inc(is_array($field) ? $field : [$field => $amount]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a negative `$inc` for the given field(s).
     *
     * @param array<string, int|float>|string $field Field name or map of field => amount.
     * @param float|int $amount The decrement amount (when `$field` is a single name).
     * @return $this
     */
    public function decrement(array|string $field, int|float $amount = 1): static
    {
        $map = is_array($field) ? $field : [$field => $amount];

        return $this->increment(array_map(
            static fn(int|float $value): int|float => -$value,
            $map,
        ));
    }

    /**
     * Adds a `$push` for the given field(s).
     *
     * @param array<string, mixed>|string $field Field name or map of field => value.
     * @param mixed $value The value to push (when `$field` is a single name).
     * @return $this
     */
    public function push(array|string $field, mixed $value = null): static
    {
        if (is_array($field)) {
            foreach ($field as $key => $item) {
                $this->updates->push($key, $item);
            }
        } else {
            $this->updates->push($field, $value);
        }

        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$pull` for the given field(s).
     *
     * @param array<string, mixed>|string $field Field name or map of field => criteria.
     * @param mixed $value The value/criteria to pull (when `$field` is a single name).
     * @return $this
     */
    public function pull(array|string $field, mixed $value = null): static
    {
        if (is_array($field)) {
            foreach ($field as $key => $item) {
                $this->updates->pull($key, $item);
            }
        } else {
            $this->updates->pull($field, $value);
        }

        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$addToSet` for the given field(s).
     *
     * @param array<string, mixed>|string $field Field name or map of field => value.
     * @param mixed $value The value to add (when `$field` is a single name).
     * @return $this
     */
    public function addToSet(array|string $field, mixed $value = null): static
    {
        if (is_array($field)) {
            foreach ($field as $key => $item) {
                $this->updates->addToSet($key, $item);
            }
        } else {
            $this->updates->addToSet($field, $value);
        }

        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$pop` for the given field(s).
     *
     * @param array<string, -1|1>|string $field Field name or map of field => direction.
     * @param -1|1 $direction `1` removes the first element, `-1` the last (when `$field` is a single name).
     * @return $this
     */
    public function pop(array|string $field, int $direction = 1): static
    {
        $this->updates->pop(is_array($field) ? $field : [$field => $direction]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$mul` for the given field(s).
     *
     * @param array<string, int|float>|string $field Field name or map of field => factor.
     * @param float|int $value The multiplier (when `$field` is a single name).
     * @return $this
     */
    public function multiply(array|string $field, int|float $value = 1): static
    {
        $this->updates->mul(is_array($field) ? $field : [$field => $value]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$rename` for the given field(s).
     *
     * @param array<string, string>|string $field Field name or map of field => new name.
     * @param string|null $value The new field name (when `$field` is a single name).
     * @return $this
     */
    public function rename(array|string $field, ?string $value = null): static
    {
        if (is_array($field)) {
            foreach ($field as $key => $item) {
                $this->updates->rename($key, $item);
            }
        } else {
            $this->updates->rename($field, $value);
        }

        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$min` for the given field(s).
     *
     * @param array<string, mixed>|string $field Field name or map of field => value.
     * @param mixed $value The minimum value (when `$field` is a single name).
     * @return $this
     */
    public function min(array|string $field, mixed $value = null): static
    {
        $this->updates->min(is_array($field) ? $field : [$field => $value]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$max` for the given field(s).
     *
     * @param array<string, mixed>|string $field Field name or map of field => value.
     * @param mixed $value The maximum value (when `$field` is a single name).
     * @return $this
     */
    public function max(array|string $field, mixed $value = null): static
    {
        $this->updates->max(is_array($field) ? $field : [$field => $value]);
        $this->dirty();

        return $this;
    }

    /**
     * Adds a `$currentDate` for the given field(s).
     *
     * @param array<string, string>|string $field Field name or map of field => type.
     * @param string|null $value The type (`date` or `timestamp`, when `$field` is a single name).
     * @return $this
     */
    public function currentDate(array|string $field, ?string $value = 'date'): static
    {
        $this->currentDateAssignments = array_merge(
            $this->currentDateAssignments,
            is_array($field) ? $field : [$field => $value],
        );
        $this->dirty();

        return $this;
    }

    /**
     * Adds `$setOnInsert` assignments applied only when an upsert inserts.
     *
     * @param array<string, mixed> $fields Field => value map.
     * @return $this
     */
    public function setOnInsert(array $fields): static
    {
        $this->updates->setOnInsert($fields);
        $this->dirty();

        return $this;
    }

    /**
     * Enables or disables `upsert` for the update.
     *
     * @param bool $upsert Whether a missing document is inserted.
     * @return $this
     */
    public function upsert(bool $upsert = true): static
    {
        $this->upsert = $upsert;
        $this->dirty();

        return $this;
    }

    /**
     * Returns whether the update is executed with `upsert: true`.
     *
     * @return bool
     */
    public function isUpsert(): bool
    {
        return $this->upsert;
    }

    /**
     * Returns the compiled update operators.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getUpdate(): array
    {
        $update = $this->updates->getUpdate();
        if ($this->currentDateAssignments !== []) {
            $update['$currentDate'] = array_merge(
                $update['$currentDate'] ?? [],
                $this->currentDateAssignments,
            );
        }

        return $update;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function compile(): array
    {
        $update = $this->getUpdate();
        if ($this->pipeline) {
            if ($update !== []) {
                throw new InvalidArgumentException(
                    'Pipeline updates cannot be combined with operator assignments.',
                );
            }

            $update = array_map(self::compileStage(...), $this->stages);
        }

        return [
            'type' => self::TYPE_UPDATE,
            'collection' => $this->collection,
            'filter' => $this->builder->getFilter(),
            'update' => $update,
            'options' => $this->upsert ? ['upsert' => true] : [],
        ];
    }

    /**
     * Compiles a pipeline stage, resolving nested aggregation expressions.
     *
     * @param mixed $stage The stage value.
     * @return mixed The compiled stage value.
     */
    protected static function compileStage(mixed $stage): mixed
    {
        if ($stage instanceof MongoExpressionInterface) {
            return $stage->getConditions();
        }

        if (is_array($stage)) {
            $compiled = [];
            foreach ($stage as $key => $value) {
                $compiled[$key] = self::compileStage($value);
            }

            return $compiled;
        }

        return $stage;
    }
}
