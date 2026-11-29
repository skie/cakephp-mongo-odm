<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use Crustum\Mongo\Database\Expression\FunctionExpression;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use InvalidArgumentException;

/**
 * MongoDB aggregation "functions" builder.
 *
 * The Mongo analog of `Cake\Database\FunctionsBuilder`: a factory that returns
 * `FunctionExpression` objects for aggregation operators. Every method renders
 * to a MongoDB operator document (`['$name' => arguments]`) via
 * `FunctionExpression::getExpression()`. Unknown operators fall back to
 * `__call()`.
 *
 * Access it through `AggregationBuilder::func()` (mirrors `$query->func()`).
 *
 * @inspired-by \Cake\Database\FunctionsBuilder
 */
class FunctionsBuilder
{
    /**
     * Returns a random value between 0 and 1.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function rand(): FunctionExpression
    {
        return new FunctionExpression('$rand');
    }

    /**
     * Returns the sum of the given expression(s).
     *
     * @param mixed $expression The expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function sum(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$sum', [$expression]);
    }

    /**
     * Returns the average of the given expression(s).
     *
     * @param mixed $expression The expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function avg(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$avg', [$expression]);
    }

    /**
     * Returns the maximum value of the given expression.
     *
     * @param mixed $expression The expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function max(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$max', [$expression]);
    }

    /**
     * Returns the minimum value of the given expression.
     *
     * @param mixed $expression The expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function min(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$min', [$expression]);
    }

    /**
     * Returns a count of documents/rows.
     *
     * Mongo's `$count` is a stage/window operator; for group counting use
     * `sum(1)`.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function count(): FunctionExpression
    {
        return new FunctionExpression('$count');
    }

    /**
     * Counts non-null values of a field inside `$group` (SQL `COUNT(field)`).
     *
     * After a LEFT JOIN / `$lookup` + `$unwind`, joined rows with no match
     * leave the field missing; a bare `$sum: 1` would count those rows too.
     * This helper adds 1 only when the field is present and non-null.
     *
     * @param string $field The field path (`articles._id` or `$articles._id`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function countField(string $field): FunctionExpression
    {
        $path = str_starts_with($field, '$') ? $field : '$' . $field;

        return $this->sum(
            $this->cond(
                $this->ne(
                    $this->coalesce([$path, null]),
                    null,
                ),
                1,
                0,
            ),
        );
    }

    /**
     * Returns one value or another depending on a condition.
     *
     * Renders as `['$cond' => [condition, then, else]]`.
     *
     * @param mixed $condition The condition expression.
     * @param mixed $then The value when the condition is true.
     * @param mixed $else The value when the condition is false.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function cond(mixed $condition, mixed $then, mixed $else): FunctionExpression
    {
        return new FunctionExpression('$cond', [$condition, $then, $else]);
    }

    /**
     * Returns one value when a field path is present, otherwise another.
     *
     * After a LEFT `$unwind`, optional associations are `missing` or `null`;
     * use this to keep the source row while projecting only matched data.
     *
     * @param mixed $expression The field path to test (`$author`, `author`, …).
     * @param mixed $whenPresent The value when the path is present.
     * @param mixed $whenMissing The value when the path is missing or null.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function condWhenPresent(mixed $expression, mixed $whenPresent, mixed $whenMissing = null): FunctionExpression
    {
        return $this->cond(
            $this->isMissingOrNull($expression),
            $whenMissing,
            $whenPresent,
        );
    }

    /**
     * Returns the BSON type of an expression (`$type`).
     *
     * @param mixed $expression The field path or expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function type(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$type', [$this->fieldPath($expression)]);
    }

    /**
     * Returns whether an expression is contained in a list (`$in`).
     *
     * Aggregation `$in` differs from query `{field: {$in: [...]}}`: the first
     * operand is any expression and the second is a literal array of values.
     *
     * @param mixed $expression The left operand.
     * @param list<mixed> $values The values to test membership against.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function inArray(mixed $expression, array $values): FunctionExpression
    {
        return new FunctionExpression('$in', [$expression, $values]);
    }

    /**
     * Returns whether a field path is missing or null after `$unwind`.
     *
     * @param mixed $expression The field path (`$author` or `author`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function isMissingOrNull(mixed $expression): FunctionExpression
    {
        return $this->inArray(
            $this->type($expression),
            ['missing', 'null'],
        );
    }

    /**
     * Concatenates strings.
     *
     * Raw `$concat` fails on non-string operands; use `concatStrings()` when
     * operands may be non-string scalars.
     *
     * @param list<mixed> $args The expressions to concatenate
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function concat(array $args): FunctionExpression
    {
        return new FunctionExpression('$concat', $args);
    }

    /**
     * Concatenates values into a string, coercing non-string scalars.
     *
     * Raw `$concat` fails on non-string operands (same strictness as
     * Postgres `concat()` before bound-param casts). This wrapper applies
     * `$toString` to int/float/bool operands. Field paths, literals and
     * expressions pass through untouched. Wrap them with `toString()`
     * yourself when the stored type is not a string.
     *
     * @param list<mixed> $args The expressions to concatenate
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function concatStrings(array $args): FunctionExpression
    {
        foreach ($args as $i => $arg) {
            if (is_int($arg) || is_float($arg) || is_bool($arg)) {
                $args[$i] = new FunctionExpression('$toString', [$arg]);
            }
        }

        return new FunctionExpression('$concat', $args);
    }

    /**
     * Returns the first non-null expression.
     *
     * @param list<mixed> $args The expressions
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function coalesce(array $args): FunctionExpression
    {
        return new FunctionExpression('$ifNull', $args);
    }

    /**
     * Converts a value to a BSON type.
     *
     * An explicit `null` `$onNull` is indistinguishable from omitting it and
     * is not rendered; pass a non-null expression to set the `onNull` option.
     *
     * @param mixed $field The input expression
     * @param string $type The target BSON type
     * @param mixed|null $onError The value to return on conversion failure
     * @param mixed|null $onNull The value to return when the input is null or missing
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function cast(
        mixed $field,
        string $type,
        mixed $onError = null,
        mixed $onNull = null,
    ): FunctionExpression {
        $spec = ['input' => $field, 'to' => $type];
        if ($onError !== null) {
            $spec['onError'] = $onError;
        }

        if ($onNull !== null) {
            $spec['onNull'] = $onNull;
        }

        return new FunctionExpression('$convert', [$spec]);
    }

    /**
     * Returns the difference between two dates.
     *
     * @param mixed $startDate The start date
     * @param mixed $endDate The end date
     * @param string $unit The unit (millisecond, second, minute, hour, day, week, month, quarter, year)
     * @param mixed|null $timezone The timezone
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function dateDiff(mixed $startDate, mixed $endDate, string $unit, mixed $timezone = null): FunctionExpression
    {
        $spec = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'unit' => $unit,
        ];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dateDiff', [$spec]);
    }

    /**
     * Extracts a date part (`year`, `month`, `dayOfMonth`, `dayOfWeek`, …).
     *
     * Mongo date operators take `{date: <expression>}`, not a bare operand;
     * an `IdentifierExpression` renders to its `$field` path form.
     *
     * @param string $part The date part
     * @param mixed $expression The date expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function extract(string $part, mixed $expression): FunctionExpression
    {
        if ($expression instanceof IdentifierExpression) {
            $expression = '$' . $expression->getIdentifier();
        }

        return new FunctionExpression('$' . $part, [['date' => $expression]]);
    }

    /**
     * Alias of `extract()`.
     *
     * @param string $part The date part
     * @param mixed $expression The date expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function datePart(string $part, mixed $expression): FunctionExpression
    {
        return $this->extract($part, $expression);
    }

    /**
     * Adds an amount to a date.
     *
     * @param mixed $startDate The start date
     * @param string $unit The unit
     * @param mixed $amount The amount
     * @param mixed|null $timezone The optional timezone
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function dateAdd(mixed $startDate, string $unit, mixed $amount, mixed $timezone = null): FunctionExpression
    {
        $spec = [
            'startDate' => $startDate,
            'unit' => $unit,
            'amount' => $amount,
        ];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dateAdd', [$spec]);
    }

    /**
     * Subtracts an amount from a date.
     *
     * @param mixed $startDate The start date
     * @param string $unit The unit
     * @param mixed $amount The amount
     * @param mixed|null $timezone The optional timezone
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function dateSubtract(
        mixed $startDate,
        string $unit,
        mixed $amount,
        mixed $timezone = null,
    ): FunctionExpression {
        $spec = [
            'startDate' => $startDate,
            'unit' => $unit,
            'amount' => $amount,
        ];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dateSubtract', [$spec]);
    }

    /**
     * Returns the day of the week.
     *
     * @param mixed $expression The date expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function dayOfWeek(mixed $expression): FunctionExpression
    {
        return $this->extract('dayOfWeek', $expression);
    }

    /**
     * Alias of `dayOfWeek()`.
     *
     * @param mixed $expression The date expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function weekday(mixed $expression): FunctionExpression
    {
        return $this->dayOfWeek($expression);
    }

    /**
     * Returns the month of a date, 1 to 12 (`$month`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function month(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$month', [$spec]);
    }

    /**
     * Returns the year of a date (`$year`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function year(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$year', [$spec]);
    }

    /**
     * Returns the current date (`$$NOW` system variable).
     *
     * The value embeds as a bare system variable, so it is returned as a string
     * rather than an operator document.
     *
     * @return string
     */
    public function now(): string
    {
        return '$$NOW';
    }

    /**
     * Returns the row number within a `$setWindowFields` window.
     *
     * Alias of {@see documentNumber()}.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function rowNumber(): FunctionExpression
    {
        return new FunctionExpression('$documentNumber');
    }

    /**
     * Returns the value from a row at an offset (window `$shift`).
     *
     * Sugar over {@see shift()}: `$by` is passed through as-is, following
     * the `$shift` sign convention (negative = preceding document).
     *
     * @param mixed $output The output expression
     * @param int $by The row offset
     * @param mixed|null $default The default value
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function lag(mixed $output, int $by, mixed $default = null): FunctionExpression
    {
        return $this->shift($output, $by, $default);
    }

    /**
     * Returns the value from a row at a negated offset (window `$shift`).
     *
     * Sugar over {@see shift()}: `$by` is negated before passing through,
     * following the `$shift` sign convention (positive = following document).
     *
     * @param mixed $output The output expression
     * @param int $by The row offset, negated before passing to `$shift`
     * @param mixed|null $default The default value
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function lead(mixed $output, int $by, mixed $default = null): FunctionExpression
    {
        return $this->shift($output, -$by, $default);
    }

    /**
     * Returns the rank of a document within a `$setWindowFields` partition (`$rank`).
     *
     * Ties share a rank and the next rank skips the tied positions
     * (e.g. 1, 2, 2, 4). Requires `sortBy`.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function rank(): FunctionExpression
    {
        return new FunctionExpression('$rank');
    }

    /**
     * Returns the dense rank of a document within a `$setWindowFields` partition (`$denseRank`).
     *
     * Ties share a rank without skipping the next position (e.g. 1, 2, 2, 3).
     * Requires `sortBy`.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function denseRank(): FunctionExpression
    {
        return new FunctionExpression('$denseRank');
    }

    /**
     * Returns the 1-based position of a document within a `$setWindowFields` partition (`$documentNumber`).
     *
     * Unlike {@see rank()}, ties get consecutive numbers. Requires `sortBy`.
     *
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function documentNumber(): FunctionExpression
    {
        return new FunctionExpression('$documentNumber');
    }

    /**
     * Renders a window `$shift`.
     *
     * `$by` follows the server convention: negative addresses a preceding
     * document, positive a following document, `0` the current one. Requires
     * `sortBy` and no `window` may be specified.
     *
     * @param mixed $output The output expression evaluated on the target document
     * @param int $by The position of the target document relative to the current one
     * @param mixed|null $default The value when the target document is outside the partition
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function shift(mixed $output, int $by, mixed $default = null): FunctionExpression
    {
        $args = ['output' => $output, 'by' => $by];
        if ($default !== null) {
            $args['default'] = $default;
        }

        return new FunctionExpression('$shift', [$args]);
    }

    /**
     * Returns the average rate of change within a window (`$derivative`).
     *
     * Requires `sortBy` and a `window` must be specified. When the `sortBy`
     * field is a date, `$unit` is required.
     *
     * @param mixed $input The numeric input expression
     * @param string|null $unit The date time unit (`week`/`day`/`hour`/`minute`/`second`/`millisecond`)
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function derivative(mixed $input, ?string $unit = null): FunctionExpression
    {
        $spec = ['input' => $input];
        if ($unit !== null) {
            $spec['unit'] = $unit;
        }

        return new FunctionExpression('$derivative', [$spec]);
    }

    /**
     * Returns the trapezoidal approximation of the area under a curve (`$integral`).
     *
     * Requires `sortBy`. When the `sortBy` field is a date, `$unit` is required.
     *
     * @param mixed $input The numeric input expression
     * @param string|null $unit The date time unit (`week`/`day`/`hour`/`minute`/`second`/`millisecond`)
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function integral(mixed $input, ?string $unit = null): FunctionExpression
    {
        $spec = ['input' => $input];
        if ($unit !== null) {
            $spec['unit'] = $unit;
        }

        return new FunctionExpression('$integral', [$spec]);
    }

    /**
     * Returns the exponential moving average over a partition (`$expMovingAvg`).
     *
     * Weighting is either `['periods' => N]` (documents with significant
     * weight) or `['alpha' => x]` (exponential decay, 0 to 1). Requires
     * `sortBy` and no `window` may be specified.
     *
     * @param mixed $input The numeric input expression
     * @param array{periods?: int, alpha?: float} $weighting The weighting (`periods` or `alpha`)
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function expMovingAvg(mixed $input, array $weighting): FunctionExpression
    {
        if (array_key_exists('periods', $weighting)) {
            $spec = ['input' => $input, 'N' => $weighting['periods']];
        } elseif (array_key_exists('alpha', $weighting)) {
            $spec = ['input' => $input, 'alpha' => $weighting['alpha']];
        } else {
            throw new InvalidArgumentException(
                "expMovingAvg() weighting must be `['periods' => int]` or `['alpha' => float]`.",
            );
        }

        return new FunctionExpression('$expMovingAvg', [$spec]);
    }

    /**
     * Fills null and missing window values by linear interpolation (`$linearFill`).
     *
     * Requires `sortBy` and no `window` may be specified.
     *
     * @param mixed $expression The expression to fill
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.3
     */
    public function linearFill(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$linearFill', [$expression]);
    }

    /**
     * Fills null and missing window values with the last non-null value (`$locf`).
     *
     * Last Observation Carried Forward. Requires `sortBy` and no `window` may
     * be specified.
     *
     * @param mixed $expression The expression to fill
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function locf(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$locf', [$expression]);
    }

    /**
     * Reads a field of a document (`$getField`).
     *
     * Without `$input` renders the bare `{ $getField: field }` shorthand
     * (implicit `$$CURRENT`); the `{ field }`-without-`input` document is
     * rejected by the server.
     *
     * @param mixed $field The field name
     * @param mixed|null $input The input document expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function jsonValue(mixed $field, mixed $input = null): FunctionExpression
    {
        if ($input === null) {
            return new FunctionExpression('$getField', [$field]);
        }

        return new FunctionExpression('$getField', [[
            'field' => $field,
            'input' => $input,
        ]]);
    }

    /**
     * Reads a document field by name (`$getField`).
     *
     * Without `$input` renders the bare `{ $getField: field }` shorthand
     * (implicit `$$CURRENT`); the `{ field }`-without-`input` document is
     * rejected by the server.
     *
     * @param string $field The field name
     * @param mixed|null $input The input document expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function getField(string $field, mixed $input = null): FunctionExpression
    {
        if ($input === null) {
            return new FunctionExpression('$getField', [$field]);
        }

        return new FunctionExpression('$getField', [[
            'field' => $field,
            'input' => $input,
        ]]);
    }

    /**
     * Builds a `$filter` array-filter expression.
     *
     * `$filter` iterates `input` and keeps the elements for which `cond`
     * (an `$expr`-style condition, e.g. built with `eq()`/`and()`/`or()`)
     * evaluates truthy. The element variable defaults to `this`; pass `$as`
     * to alias each element (referenced as `$$as.field`). Pass `$limit` to
     * cap the number of returned elements.
     *
     * Called with two arguments the second one is the condition and no alias
     * is set: `filter($input, $cond)`.
     *
     * @param mixed $input The input array expression (`$field` path or expression).
     * @param mixed|null $as The element variable name (without `$`) or the condition when called with two arguments.
     * @param mixed|null $cond The filter condition expression.
     * @param mixed|null $limit The optional maximum number of elements to return.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function filter(mixed $input, mixed $as = null, mixed $cond = null, mixed $limit = null): FunctionExpression
    {
        if (func_num_args() === 2) {
            $cond = $as;
            $as = null;
        }

        $spec = ['input' => $input];
        if ($as !== null) {
            $spec['as'] = $as;
        }

        $spec['cond'] = $cond;
        if ($limit !== null) {
            $spec['limit'] = $limit;
        }

        return new FunctionExpression('$filter', [$spec]);
    }

    /**
     * Builds a `$map` array-transform expression.
     *
     * `$map` iterates `input` and replaces the array with the values produced
     * by `in` (a field path, projection object, or nested operator
     * expression). The element variable defaults to `this`; pass `$as` to
     * alias each element (referenced as `$$as.field`).
     *
     * Called with two arguments the second one is the per-element output and
     * no alias is set: `map($input, $in)`.
     *
     * @param mixed $input The input array expression (`$field` path or expression).
     * @param mixed|null $as The element variable name (without `$`) or the output expression when called with two arguments.
     * @param mixed|null $in The per-element output expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function map(mixed $input, mixed $as = null, mixed $in = null): FunctionExpression
    {
        if (func_num_args() === 2) {
            $in = $as;
            $as = null;
        }

        $spec = ['input' => $input];
        if ($as !== null) {
            $spec['as'] = $as;
        }

        $spec['in'] = $in;

        return new FunctionExpression('$map', [$spec]);
    }

    /**
     * Builds a `$sortArray` in-document array sort expression.
     *
     * Sorts the elements of `input` by the field/direction map in `sortBy`.
     * Used when association sort must apply to a loaded lookup array rather
     * than the top-level result set.
     *
     * @param mixed $input The input array expression (`$field` path or expression).
     * @param array<string, int|string> $sortBy The sort field map.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function sortArray(mixed $input, array $sortBy): FunctionExpression
    {
        return new FunctionExpression('$sortArray', [[
            'input' => $input,
            'sortBy' => $sortBy,
        ]]);
    }

    /**
     * Builds an `$eq` comparison expression.
     *
     * Renders as `['$eq' => [$left, $right]]`, the `$expr` form used inside
     * `$filter` / `$cond` (aggregation) documents, not the query `{field: value}`
     * form.
     *
     * @param mixed $left The left operand (e.g. `$$item.field`).
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function eq(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$eq', [$left, $right]);
    }

    /**
     * Builds an `$ne` comparison expression.
     *
     * @param mixed $left The left operand (e.g. `$$item.field`).
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function ne(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$ne', [$left, $right]);
    }

    /**
     * Builds a `$gt` comparison expression.
     *
     * @param mixed $left The left operand.
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function gt(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$gt', [$left, $right]);
    }

    /**
     * Builds a `$gte` comparison expression.
     *
     * @param mixed $left The left operand.
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function gte(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$gte', [$left, $right]);
    }

    /**
     * Builds a `$lt` comparison expression.
     *
     * @param mixed $left The left operand.
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function lt(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$lt', [$left, $right]);
    }

    /**
     * Builds a `$lte` comparison expression.
     *
     * @param mixed $left The left operand.
     * @param mixed $right The right operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function lte(mixed $left, mixed $right): FunctionExpression
    {
        return new FunctionExpression('$lte', [$left, $right]);
    }

    /**
     * Builds a `$not` expression.
     *
     * @param mixed $expression The operand to negate.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function not(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$not', [$expression]);
    }

    /**
     * Builds a `$regexMatch` expression.
     *
     * @param mixed $input The value to test.
     * @param string $regex The regex pattern.
     * @param string|null $options The optional regex options (e.g. `'i'`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function regexMatch(mixed $input, string $regex, ?string $options = null): FunctionExpression
    {
        $spec = [
            'input' => $input,
            'regex' => $regex,
        ];
        if ($options !== null) {
            $spec['options'] = $options;
        }

        return new FunctionExpression('$regexMatch', [$spec]);
    }

    /**
     * Builds an `$and` group expression.
     *
     * @param list<mixed> $expressions The condition expressions to AND together.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function and(array $expressions): FunctionExpression
    {
        return new FunctionExpression('$and', [$expressions]);
    }

    /**
     * Builds an `$or` group expression.
     *
     * @param list<mixed> $expressions The condition expressions to OR together.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function or(array $expressions): FunctionExpression
    {
        return new FunctionExpression('$or', [$expressions]);
    }

    /**
     * Builds a `$nor` group expression.
     *
     * `$nor` is the array form used to negate a list of conditions inside an
     * aggregation expression (the unary `$not` only takes one operand).
     *
     * @param list<mixed> $expressions The condition expressions to negate.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function nor(array $expressions): FunctionExpression
    {
        return new FunctionExpression('$nor', [$expressions]);
    }

    /**
     * Builds a `$literal` expression.
     *
     * @param mixed $value The literal value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function literal(mixed $value): FunctionExpression
    {
        return new FunctionExpression('$literal', [$value]);
    }

    /**
     * Wraps an aggregation expression as an `$expr` match operand.
     *
     * The operand renders verbatim. Never build it from user-controlled
     * data (NoSQL-injection surface).
     *
     * @param mixed $expression The inner expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function expr(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$expr', [$expression]);
    }

    /**
     * Converts a value to a string.
     *
     * @param mixed $expression The input expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function toString(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toString', [$expression]);
    }

    /**
     * Converts a value to an integer.
     *
     * @param mixed $expression The input expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function toInt(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toInt', [$expression]);
    }

    /**
     * Returns a substring of a string expression.
     *
     * @param mixed $string The string expression
     * @param mixed $start The start index (0-based; must be non-negative)
     * @param mixed $length The number of characters to return
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function substr(mixed $string, mixed $start, mixed $length): FunctionExpression
    {
        return new FunctionExpression('$substrCP', [$string, $start, $length]);
    }

    /**
     * Returns the number of characters in a string expression.
     *
     * @param mixed $expression The string expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function strLenCP(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$strLenCP', [$expression]);
    }

    /**
     * Returns the string length (cake `LENGTH()` parity using Mongo `$strLenCP`).
     *
     * Accepts a bare field name or cake's `['field' => 'identifier']` marker.
     *
     * @param mixed $expression The string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function length(mixed $expression): FunctionExpression
    {
        if (is_array($expression) && count($expression) === 1) {
            $key = array_key_first($expression);
            if (is_string($key) && ($expression[$key] ?? null) === 'identifier') {
                $expression = '$' . $key;
            }
        }

        return new FunctionExpression('$strLenCP', [$expression]);
    }

    /**
     * Subtracts numbers.
     *
     * @param mixed $first The first number
     * @param mixed $second The number to subtract
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function subtract(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$subtract', [$first, $second]);
    }

    /**
     * Adds numbers.
     *
     * @param mixed ...$values The numbers to add
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function add(mixed ...$values): FunctionExpression
    {
        return new FunctionExpression('$add', $values);
    }

    /**
     * Multiplies numbers.
     *
     * @param mixed ...$values The numbers to multiply
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function multiply(mixed ...$values): FunctionExpression
    {
        return new FunctionExpression('$multiply', $values);
    }

    /**
     * Returns the remainder of dividing the first number by the second.
     *
     * @param mixed $first The dividend
     * @param mixed $second The divisor
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function mod(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$mod', [$first, $second]);
    }

    /**
     * Returns the sine of a value measured in radians (`$sin`).
     *
     * @param mixed $expression The angle in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function sin(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$sin', [$expression]);
    }

    /**
     * Returns the hyperbolic sine of a value measured in radians (`$sinh`).
     *
     * @param mixed $expression The value in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function sinh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$sinh', [$expression]);
    }

    /**
     * Returns the cosine of a value measured in radians (`$cos`).
     *
     * @param mixed $expression The angle in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function cos(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$cos', [$expression]);
    }

    /**
     * Returns the hyperbolic cosine of a value measured in radians (`$cosh`).
     *
     * @param mixed $expression The value in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function cosh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$cosh', [$expression]);
    }

    /**
     * Returns the tangent of a value measured in radians (`$tan`).
     *
     * @param mixed $expression The angle in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function tan(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$tan', [$expression]);
    }

    /**
     * Returns the hyperbolic tangent of a value measured in radians (`$tanh`).
     *
     * @param mixed $expression The value in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function tanh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$tanh', [$expression]);
    }

    /**
     * Returns the inverse sine (arc sine) of a value in radians (`$asin`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function asin(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$asin', [$expression]);
    }

    /**
     * Returns the inverse hyperbolic sine of a value in radians (`$asinh`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function asinh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$asinh', [$expression]);
    }

    /**
     * Returns the inverse cosine (arc cosine) of a value in radians (`$acos`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function acos(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$acos', [$expression]);
    }

    /**
     * Returns the inverse hyperbolic cosine of a value in radians (`$acosh`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function acosh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$acosh', [$expression]);
    }

    /**
     * Returns the inverse tangent (arc tangent) of a value in radians (`$atan`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function atan(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$atan', [$expression]);
    }

    /**
     * Returns the inverse hyperbolic tangent of a value in radians (`$atanh`).
     *
     * @param mixed $expression The value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function atanh(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$atanh', [$expression]);
    }

    /**
     * Returns the inverse tangent of `y / x` in radians (`$atan2`).
     *
     * @param mixed $y The y coordinate.
     * @param mixed $x The x coordinate.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function atan2(mixed $y, mixed $x): FunctionExpression
    {
        return new FunctionExpression('$atan2', [$y, $x]);
    }

    /**
     * Converts a value from degrees to radians (`$degreesToRadians`).
     *
     * @param mixed $expression The value in degrees.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function degreesToRadians(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$degreesToRadians', [$expression]);
    }

    /**
     * Converts a value from radians to degrees (`$radiansToDegrees`).
     *
     * @param mixed $expression The value in radians.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function radiansToDegrees(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$radiansToDegrees', [$expression]);
    }

    /**
     * Returns the result of a bitwise AND (`$bitAnd`).
     *
     * @param mixed ...$values The int/long operands.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 6.3
     */
    public function bitAnd(mixed ...$values): FunctionExpression
    {
        return new FunctionExpression('$bitAnd', $values);
    }

    /**
     * Returns the result of a bitwise OR (`$bitOr`).
     *
     * @param mixed ...$values The int/long operands.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 6.3
     */
    public function bitOr(mixed ...$values): FunctionExpression
    {
        return new FunctionExpression('$bitOr', $values);
    }

    /**
     * Returns the result of a bitwise XOR (`$bitXor`).
     *
     * @param mixed ...$values The int/long operands.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 6.3
     */
    public function bitXor(mixed ...$values): FunctionExpression
    {
        return new FunctionExpression('$bitXor', $values);
    }

    /**
     * Returns the result of a bitwise NOT (`$bitNot`).
     *
     * @param mixed $expression The int/long operand.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 6.3
     */
    public function bitNot(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$bitNot', [$expression]);
    }

    /**
     * Returns a set with elements that appear in any input set (`$setUnion`).
     *
     * @param mixed ...$sets The input array expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function setUnion(mixed ...$sets): FunctionExpression
    {
        return new FunctionExpression('$setUnion', $sets);
    }

    /**
     * Returns a set with elements that appear in all input sets (`$setIntersection`).
     *
     * @param mixed ...$sets The input array expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function setIntersection(mixed ...$sets): FunctionExpression
    {
        return new FunctionExpression('$setIntersection', $sets);
    }

    /**
     * Returns elements that appear in the first set but not the second (`$setDifference`).
     *
     * @param mixed $first The first set expression.
     * @param mixed $second The second set expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function setDifference(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$setDifference', [$first, $second]);
    }

    /**
     * Returns whether all elements of the first set appear in the second (`$setIsSubset`).
     *
     * @param mixed $first The first set expression.
     * @param mixed $second The second set expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function setIsSubset(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$setIsSubset', [$first, $second]);
    }

    /**
     * Returns whether the input sets have the same distinct elements (`$setEquals`).
     *
     * @param mixed ...$sets The input array expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function setEquals(mixed ...$sets): FunctionExpression
    {
        return new FunctionExpression('$setEquals', $sets);
    }

    /**
     * Returns true when no element of a set evaluates to false (`$allElementsTrue`).
     *
     * @param mixed $array The input array expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function allElementsTrue(mixed $array): FunctionExpression
    {
        return new FunctionExpression('$allElementsTrue', [[$array]]);
    }

    /**
     * Returns true when any element of a set evaluates to true (`$anyElementTrue`).
     *
     * @param mixed $array The input array expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 2.6
     */
    public function anyElementTrue(mixed $array): FunctionExpression
    {
        return new FunctionExpression('$anyElementTrue', [[$array]]);
    }

    /**
     * Returns the size of a string or binary value in bytes (`$binarySize`).
     *
     * @param mixed $expression The string or binary expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function binarySize(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$binarySize', [$expression]);
    }

    /**
     * Returns the size of a document in bytes when encoded as BSON (`$bsonSize`).
     *
     * @param mixed $expression The document expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function bsonSize(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$bsonSize', [$expression]);
    }

    /**
     * Returns the element at the given array index (`$arrayElemAt`).
     *
     * @param mixed $array The input array expression.
     * @param mixed $index The index expression (negative counts from the end).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function arrayElemAt(mixed $array, mixed $index): FunctionExpression
    {
        return new FunctionExpression('$arrayElemAt', [$array, $index]);
    }

    /**
     * Returns whether an expression resolves to an array (`$isArray`).
     *
     * @param mixed $expression The expression to test.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function isArray(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$isArray', [$expression]);
    }

    /**
     * Returns the number of elements in an array (`$size`).
     *
     * @param mixed $array The input array expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function arraySize(mixed $array): FunctionExpression
    {
        return new FunctionExpression('$size', [$array]);
    }

    /**
     * Concatenates arrays into a single array (`$concatArrays`).
     *
     * @param mixed ...$arrays The input array expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function concatArrays(mixed ...$arrays): FunctionExpression
    {
        return new FunctionExpression('$concatArrays', $arrays);
    }

    /**
     * Converts an array into a single document (`$arrayToObject`).
     *
     * @param mixed $array The input array expression.
     * @param mixed $literal When truthy the input is treated as a literal value.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function arrayToObject(mixed $array, mixed $literal = false): FunctionExpression
    {
        if ($literal) {
            return new FunctionExpression('$arrayToObject', [['$literal' => $array]]);
        }

        return new FunctionExpression('$arrayToObject', [$array]);
    }

    /**
     * Converts a document into an array of `k`/`v` documents (`$objectToArray`).
     *
     * @param mixed $object The input document expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function objectToArray(mixed $object): FunctionExpression
    {
        return new FunctionExpression('$objectToArray', [$object]);
    }

    /**
     * Searches an array for a value and returns the first index (`$indexOfArray`).
     *
     * @param mixed $array The input array expression.
     * @param mixed $search The value to search for.
     * @param mixed|null $start The optional start index.
     * @param mixed|null $end The optional end index (requires `$start`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function indexOfArray(
        mixed $array,
        mixed $search,
        mixed $start = null,
        mixed $end = null,
    ): FunctionExpression {
        $args = [$array, $search];
        if ($start !== null) {
            $args[] = $start;
            if ($end !== null) {
                $args[] = $end;
            }
        }

        return new FunctionExpression('$indexOfArray', $args);
    }

    /**
     * Returns a subset of an array (`$slice`).
     *
     * @param mixed $array The input array expression.
     * @param mixed $n The number of elements to return.
     * @param mixed|null $position The optional start position.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function slice(mixed $array, mixed $n, mixed $position = null): FunctionExpression
    {
        $args = [$array];
        if ($position !== null) {
            $args[] = $position;
        }

        $args[] = $n;

        return new FunctionExpression('$slice', $args);
    }

    /**
     * Combines array elements into a single value (`$reduce`).
     *
     * @param mixed $input The input array expression.
     * @param mixed $initialValue The initial cumulative value.
     * @param mixed $in The expression applied to each element.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function reduce(mixed $input, mixed $initialValue, mixed $in): FunctionExpression
    {
        return new FunctionExpression('$reduce', [[
            'input' => $input,
            'initialValue' => $initialValue,
            'in' => $in,
        ]]);
    }

    /**
     * Returns an array with the elements in reverse order (`$reverseArray`).
     *
     * @param mixed $array The input array expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function reverseArray(mixed $array): FunctionExpression
    {
        return new FunctionExpression('$reverseArray', [$array]);
    }

    /**
     * Transposes an array of input arrays (`$zip`).
     *
     * @param list<mixed> $inputs The input array expressions.
     * @param mixed|null $defaults The default values for uneven inputs.
     * @param bool|null $useLongestLength Whether to use the longest input length.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function zip(
        array $inputs,
        mixed $defaults = null,
        ?bool $useLongestLength = null,
    ): FunctionExpression {
        $spec = ['inputs' => $inputs];
        if ($defaults !== null) {
            $spec['defaults'] = $defaults;
        }

        if ($useLongestLength !== null) {
            $spec['useLongestLength'] = $useLongestLength;
        }

        return new FunctionExpression('$zip', [$spec]);
    }

    /**
     * Returns an array with a generated sequence of numbers (`$range`).
     *
     * Listed once: the operator appears in both the array and misc catalogs.
     *
     * @param mixed $start The start of the sequence (inclusive).
     * @param mixed $end The exclusive upper limit of the sequence.
     * @param mixed|null $step The optional non-zero increment (defaults to 1).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function range(mixed $start, mixed $end, mixed $step = null): FunctionExpression
    {
        $args = [$start, $end];
        if ($step !== null) {
            $args[] = $step;
        }

        return new FunctionExpression('$range', $args);
    }

    /**
     * Randomly selects documents at a given rate (`$sampleRate`).
     *
     * @param mixed $rate The sample rate as a float between 0 and 1.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function sampleRate(mixed $rate): FunctionExpression
    {
        return new FunctionExpression('$sampleRate', [$rate]);
    }

    /**
     * Converts a string to lowercase (`$toLower`).
     *
     * @param mixed $expression The input string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function toLower(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toLower', [$expression]);
    }

    /**
     * Converts a string to uppercase (`$toUpper`).
     *
     * @param mixed $expression The input string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function toUpper(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toUpper', [$expression]);
    }

    /**
     * Divides a string into an array of substrings (`$split`).
     *
     * @param mixed $string The string expression to split.
     * @param mixed $delimiter The delimiter expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function split(mixed $string, mixed $delimiter): FunctionExpression
    {
        return new FunctionExpression('$split', [$string, $delimiter]);
    }

    /**
     * Returns a substring by UTF-8 byte index (`$substrBytes`).
     *
     * `substr()` already covers `$substrCP`; only the bytes variant is new.
     *
     * @param mixed $string The string expression.
     * @param mixed $index The byte index to start from.
     * @param mixed $count The number of bytes to return.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function substrBytes(mixed $string, mixed $index, mixed $count): FunctionExpression
    {
        return new FunctionExpression('$substrBytes', [$string, $index, $count]);
    }

    /**
     * Returns the number of UTF-8 encoded bytes in a string (`$strLenBytes`).
     *
     * @param mixed $expression The input string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function strLenBytes(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$strLenBytes', [$expression]);
    }

    /**
     * Removes whitespace or the given characters from both ends (`$trim`).
     *
     * @param mixed $input The input string expression.
     * @param mixed|null $chars The optional characters to trim.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function trim(mixed $input, mixed $chars = null): FunctionExpression
    {
        $spec = ['input' => $input];
        if ($chars !== null) {
            $spec['chars'] = $chars;
        }

        return new FunctionExpression('$trim', [$spec]);
    }

    /**
     * Removes whitespace or the given characters from the start (`$ltrim`).
     *
     * @param mixed $input The input string expression.
     * @param mixed|null $chars The optional characters to trim.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function ltrim(mixed $input, mixed $chars = null): FunctionExpression
    {
        $spec = ['input' => $input];
        if ($chars !== null) {
            $spec['chars'] = $chars;
        }

        return new FunctionExpression('$ltrim', [$spec]);
    }

    /**
     * Removes whitespace or the given characters from the end (`$rtrim`).
     *
     * @param mixed $input The input string expression.
     * @param mixed|null $chars The optional characters to trim.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function rtrim(mixed $input, mixed $chars = null): FunctionExpression
    {
        $spec = ['input' => $input];
        if ($chars !== null) {
            $spec['chars'] = $chars;
        }

        return new FunctionExpression('$rtrim', [$spec]);
    }

    /**
     * Returns the UTF-8 byte index of a substring (`$indexOfBytes`).
     *
     * @param mixed $string The string expression to search.
     * @param mixed $substring The substring expression.
     * @param mixed|null $start The optional start index.
     * @param mixed|null $end The optional end index (requires `$start`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function indexOfBytes(
        mixed $string,
        mixed $substring,
        mixed $start = null,
        mixed $end = null,
    ): FunctionExpression {
        $args = [$string, $substring];
        if ($start !== null) {
            $args[] = $start;
            if ($end !== null) {
                $args[] = $end;
            }
        }

        return new FunctionExpression('$indexOfBytes', $args);
    }

    /**
     * Returns the UTF-8 code point index of a substring (`$indexOfCP`).
     *
     * @param mixed $string The string expression to search.
     * @param mixed $substring The substring expression.
     * @param mixed|null $start The optional start index.
     * @param mixed|null $end The optional end index (requires `$start`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function indexOfCP(
        mixed $string,
        mixed $substring,
        mixed $start = null,
        mixed $end = null,
    ): FunctionExpression {
        $args = [$string, $substring];
        if ($start !== null) {
            $args[] = $start;
            if ($end !== null) {
                $args[] = $end;
            }
        }

        return new FunctionExpression('$indexOfCP', $args);
    }

    /**
     * Returns regex match details for the first match (`$regexFind`).
     *
     * @param mixed $input The string expression to search.
     * @param mixed $regex The regex pattern expression.
     * @param mixed|null $options The optional regex options (e.g. `'i'`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function regexFind(mixed $input, mixed $regex, mixed $options = null): FunctionExpression
    {
        $spec = ['input' => $input, 'regex' => $regex];
        if ($options !== null) {
            $spec['options'] = $options;
        }

        return new FunctionExpression('$regexFind', [$spec]);
    }

    /**
     * Returns regex match details for every match (`$regexFindAll`).
     *
     * @param mixed $input The string expression to search.
     * @param mixed $regex The regex pattern expression.
     * @param mixed|null $options The optional regex options (e.g. `'i'`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.2
     */
    public function regexFindAll(
        mixed $input,
        mixed $regex,
        mixed $options = null,
    ): FunctionExpression {
        $spec = ['input' => $input, 'regex' => $regex];
        if ($options !== null) {
            $spec['options'] = $options;
        }

        return new FunctionExpression('$regexFindAll', [$spec]);
    }

    /**
     * Replaces the first occurrence of a search string (`$replaceOne`).
     *
     * @param mixed $input The input string expression.
     * @param mixed $find The search string expression.
     * @param mixed $replacement The replacement string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function replaceOne(mixed $input, mixed $find, mixed $replacement): FunctionExpression
    {
        return new FunctionExpression('$replaceOne', [[
            'input' => $input,
            'find' => $find,
            'replacement' => $replacement,
        ]]);
    }

    /**
     * Replaces all occurrences of a search string (`$replaceAll`).
     *
     * @param mixed $input The input string expression.
     * @param mixed $find The search string expression.
     * @param mixed $replacement The replacement string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function replaceAll(mixed $input, mixed $find, mixed $replacement): FunctionExpression
    {
        return new FunctionExpression('$replaceAll', [[
            'input' => $input,
            'find' => $find,
            'replacement' => $replacement,
        ]]);
    }

    /**
     * Compares two strings case-insensitively (`$strcasecmp`).
     *
     * The wire operator is all-lowercase `$strcasecmp`.
     *
     * @param mixed $first The first string expression.
     * @param mixed $second The second string expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function strCaseCmp(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$strcasecmp', [$first, $second]);
    }

    /**
     * Returns a date as a formatted string (`$dateToString`).
     *
     * @param mixed $date The date expression.
     * @param string|null $format The optional format string.
     * @param mixed|null $timezone The optional timezone.
     * @param mixed|null $onNull The value when the date is null or missing.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dateToString(
        mixed $date,
        ?string $format = null,
        mixed $timezone = null,
        mixed $onNull = null,
    ): FunctionExpression {
        $spec = ['date' => $date];
        if ($format !== null) {
            $spec['format'] = $format;
        }

        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        if ($onNull !== null) {
            $spec['onNull'] = $onNull;
        }

        return new FunctionExpression('$dateToString', [$spec]);
    }

    /**
     * Converts a date/time string to a date object (`$dateFromString`).
     *
     * @param mixed $dateString The date/time string expression.
     * @param mixed|null $format The optional format string.
     * @param mixed|null $timezone The optional timezone.
     * @param mixed|null $onError The value when parsing fails.
     * @param mixed|null $onNull The value when the input is null or missing.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dateFromString(
        mixed $dateString,
        mixed $format = null,
        mixed $timezone = null,
        mixed $onError = null,
        mixed $onNull = null,
    ): FunctionExpression {
        $spec = ['dateString' => $dateString];
        if ($format !== null) {
            $spec['format'] = $format;
        }

        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        if ($onError !== null) {
            $spec['onError'] = $onError;
        }

        if ($onNull !== null) {
            $spec['onNull'] = $onNull;
        }

        return new FunctionExpression('$dateFromString', [$spec]);
    }

    /**
     * Builds a date from calendar parts (`$dateFromParts`).
     *
     * @param mixed $year The calendar year (1-9999).
     * @param mixed|null $month The month (1-12, defaults to 1).
     * @param mixed|null $day The day of month (1-31, defaults to 1).
     * @param mixed|null $hour The hour (0-23, defaults to 0).
     * @param mixed|null $minute The minute (0-59, defaults to 0).
     * @param mixed|null $second The second (0-59, defaults to 0).
     * @param mixed|null $millisecond The millisecond (0-999, defaults to 0).
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dateFromParts(
        mixed $year,
        mixed $month = null,
        mixed $day = null,
        mixed $hour = null,
        mixed $minute = null,
        mixed $second = null,
        mixed $millisecond = null,
        mixed $timezone = null,
    ): FunctionExpression {
        $spec = ['year' => $year];
        if ($month !== null) {
            $spec['month'] = $month;
        }

        if ($day !== null) {
            $spec['day'] = $day;
        }

        if ($hour !== null) {
            $spec['hour'] = $hour;
        }

        if ($minute !== null) {
            $spec['minute'] = $minute;
        }

        if ($second !== null) {
            $spec['second'] = $second;
        }

        if ($millisecond !== null) {
            $spec['millisecond'] = $millisecond;
        }

        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dateFromParts', [$spec]);
    }

    /**
     * Builds a date from ISO week parts (`$dateFromParts` with ISO fields).
     *
     * MongoDB models ISO week dates through `$dateFromParts`; this renders
     * `$dateFromParts` with `isoWeekYear`/`isoWeek`/`isoDayOfWeek` fields.
     *
     * @param mixed $isoWeekYear The ISO week date year (1-9999).
     * @param mixed|null $isoWeek The week of year (1-53, defaults to 1).
     * @param mixed|null $isoDayOfWeek The day of week, Monday 1 to Sunday 7 (defaults to 1).
     * @param mixed|null $hour The hour (0-23, defaults to 0).
     * @param mixed|null $minute The minute (0-59, defaults to 0).
     * @param mixed|null $second The second (0-59, defaults to 0).
     * @param mixed|null $millisecond The millisecond (0-999, defaults to 0).
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dateFromIsoWeekParts(
        mixed $isoWeekYear,
        mixed $isoWeek = null,
        mixed $isoDayOfWeek = null,
        mixed $hour = null,
        mixed $minute = null,
        mixed $second = null,
        mixed $millisecond = null,
        mixed $timezone = null,
    ): FunctionExpression {
        $spec = ['isoWeekYear' => $isoWeekYear];
        if ($isoWeek !== null) {
            $spec['isoWeek'] = $isoWeek;
        }

        if ($isoDayOfWeek !== null) {
            $spec['isoDayOfWeek'] = $isoDayOfWeek;
        }

        if ($hour !== null) {
            $spec['hour'] = $hour;
        }

        if ($minute !== null) {
            $spec['minute'] = $minute;
        }

        if ($second !== null) {
            $spec['second'] = $second;
        }

        if ($millisecond !== null) {
            $spec['millisecond'] = $millisecond;
        }

        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dateFromParts', [$spec]);
    }

    /**
     * Returns the constituent parts of a date (`$dateToParts`).
     *
     * @param mixed $date The input date expression.
     * @param mixed|null $timezone The optional timezone.
     * @param bool|null $iso8601 Whether to use ISO week date fields.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dateToParts(
        mixed $date,
        mixed $timezone = null,
        ?bool $iso8601 = null,
    ): FunctionExpression {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        if ($iso8601 !== null) {
            $spec['iso8601'] = $iso8601;
        }

        return new FunctionExpression('$dateToParts', [$spec]);
    }

    /**
     * Truncates a date to a time unit (`$dateTrunc`).
     *
     * @param mixed $date The date expression.
     * @param mixed $unit The unit (year, quarter, week, month, day, hour, minute, second).
     * @param mixed|null $binSize The optional numeric bin size (defaults to 1).
     * @param mixed|null $timezone The optional timezone.
     * @param mixed|null $startOfWeek The optional start of week for week units.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function dateTrunc(
        mixed $date,
        mixed $unit,
        mixed $binSize = null,
        mixed $timezone = null,
        mixed $startOfWeek = null,
    ): FunctionExpression {
        $spec = ['date' => $date, 'unit' => $unit];
        if ($binSize !== null) {
            $spec['binSize'] = $binSize;
        }

        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        if ($startOfWeek !== null) {
            $spec['startOfWeek'] = $startOfWeek;
        }

        return new FunctionExpression('$dateTrunc', [$spec]);
    }

    /**
     * Returns the ISO 8601 week number (`$isoWeek`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function isoWeek(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$isoWeek', [$spec]);
    }

    /**
     * Returns the ISO 8601 week-numbering year (`$isoWeekYear`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function isoWeekYear(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$isoWeekYear', [$spec]);
    }

    /**
     * Returns the ISO 8601 weekday number, Monday 1 to Sunday 7 (`$isoDayOfWeek`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function isoDayOfWeek(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$isoDayOfWeek', [$spec]);
    }

    /**
     * Returns the hour of a date, 0 to 23 (`$hour`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function hour(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$hour', [$spec]);
    }

    /**
     * Returns the minute of a date, 0 to 59 (`$minute`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function minute(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$minute', [$spec]);
    }

    /**
     * Returns the second of a date, 0 to 60 for leap seconds (`$second`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function second(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$second', [$spec]);
    }

    /**
     * Returns the millisecond of a date, 0 to 999 (`$millisecond`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function millisecond(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$millisecond', [$spec]);
    }

    /**
     * Returns the week number of a date, 0 to 53 (`$week`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function week(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$week', [$spec]);
    }

    /**
     * Returns the day of the month, 1 to 31 (`$dayOfMonth`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dayOfMonth(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dayOfMonth', [$spec]);
    }

    /**
     * Returns the day of the year, 1 to 366 (`$dayOfYear`).
     *
     * @param mixed $date The date expression.
     * @param mixed|null $timezone The optional timezone.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function dayOfYear(mixed $date, mixed $timezone = null): FunctionExpression
    {
        $spec = ['date' => $date];
        if ($timezone !== null) {
            $spec['timezone'] = $timezone;
        }

        return new FunctionExpression('$dayOfYear', [$spec]);
    }

    /**
     * Returns the seconds from a timestamp (`$tsSecond`).
     *
     * @param mixed $timestamp Any expression resolving to a timestamp.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.1
     */
    public function tsSecond(mixed $timestamp): FunctionExpression
    {
        return new FunctionExpression('$tsSecond', [$timestamp]);
    }

    /**
     * Returns the incrementing ordinal from a timestamp (`$tsIncrement`).
     *
     * The ordinal distinguishes operations that happened in the same second.
     *
     * @param mixed $timestamp Any expression resolving to a timestamp.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.1
     */
    public function tsIncrement(mixed $timestamp): FunctionExpression
    {
        return new FunctionExpression('$tsIncrement', [$timestamp]);
    }

    /**
     * Evaluates case branches in order and returns the first match (`$switch`).
     *
     * Named `switchExpr` because `switch` is a reserved word.
     *
     * @param list<array{case: mixed, then: mixed}> $branches The branch documents.
     * @param mixed|null $default The value when no branch matches.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.4
     */
    public function switchExpr(array $branches, mixed $default = null): FunctionExpression
    {
        $spec = ['branches' => $branches];
        if ($default !== null) {
            $spec['default'] = $default;
        }

        return new FunctionExpression('$switch', [$spec]);
    }

    /**
     * Converts a value to a boolean (`$toBool`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toBool(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toBool', [$expression]);
    }

    /**
     * Converts a value to a date (`$toDate`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toDate(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toDate', [$expression]);
    }

    /**
     * Converts a value to a Decimal128 (`$toDecimal`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toDecimal(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toDecimal', [$expression]);
    }

    /**
     * Converts a value to a double (`$toDouble`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toDouble(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toDouble', [$expression]);
    }

    /**
     * Converts a value to a long (`$toLong`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toLong(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toLong', [$expression]);
    }

    /**
     * Converts a value to an ObjectId (`$toObjectId`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.0
     */
    public function toObjectId(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$toObjectId', [$expression]);
    }

    /**
     * Returns whether an expression resolves to a number (`$isNumber`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function isNumber(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$isNumber', [$expression]);
    }

    /**
     * Returns an array of expression values per group (`$push`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function push(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$push', [$expression]);
    }

    /**
     * Returns an array of unique expression values per group (`$addToSet`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function addToSet(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$addToSet', [$expression]);
    }

    /**
     * Returns the first value per group (`$first`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function first(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$first', [$expression]);
    }

    /**
     * Returns the last value per group (`$last`).
     *
     * @param mixed $expression The input expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function last(mixed $expression): FunctionExpression
    {
        return new FunctionExpression('$last', [$expression]);
    }

    /**
     * Returns the first `n` elements within a group (`$firstN`).
     *
     * Also available as an array operator returning the first `n` elements
     * of an array. Meaningful only under an explicit sort order.
     *
     * @param mixed $input The grouped values (or the array) to take from
     * @param mixed $n The number of elements, a positive integral expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function firstN(mixed $input, mixed $n): FunctionExpression
    {
        return new FunctionExpression('$firstN', [[
            'input' => $input,
            'n' => $n,
        ]]);
    }

    /**
     * Returns the last `n` elements within a group (`$lastN`).
     *
     * Also available as an array operator returning the last `n` elements
     * of an array. Meaningful only under an explicit sort order.
     *
     * @param mixed $input The grouped values (or the array) to take from
     * @param mixed $n The number of elements, a positive integral expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function lastN(mixed $input, mixed $n): FunctionExpression
    {
        return new FunctionExpression('$lastN', [[
            'input' => $input,
            'n' => $n,
        ]]);
    }

    /**
     * Returns the `n` largest elements within a group (`$maxN`).
     *
     * Null and missing values are ignored. Also available as an array
     * operator returning the `n` largest values of an array.
     *
     * @param mixed $input The grouped values (or the array) to take from
     * @param mixed $n The number of elements, a positive integral expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function maxN(mixed $input, mixed $n): FunctionExpression
    {
        return new FunctionExpression('$maxN', [[
            'input' => $input,
            'n' => $n,
        ]]);
    }

    /**
     * Returns the `n` smallest elements within a group (`$minN`).
     *
     * Null and missing values are ignored. Also available as an array
     * operator returning the `n` smallest values of an array.
     *
     * @param mixed $input The grouped values (or the array) to take from
     * @param mixed $n The number of elements, a positive integral expression
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function minN(mixed $input, mixed $n): FunctionExpression
    {
        return new FunctionExpression('$minN', [[
            'input' => $input,
            'n' => $n,
        ]]);
    }

    /**
     * Returns the population standard deviation (`$stdDevPop`).
     *
     * @param mixed ...$expressions The input expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function stdDevPop(mixed ...$expressions): FunctionExpression
    {
        return new FunctionExpression('$stdDevPop', $expressions);
    }

    /**
     * Returns the sample standard deviation (`$stdDevSamp`).
     *
     * @param mixed ...$expressions The input expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function stdDevSamp(mixed ...$expressions): FunctionExpression
    {
        return new FunctionExpression('$stdDevSamp', $expressions);
    }

    /**
     * Combines multiple documents into a single document (`$mergeObjects`).
     *
     * @param mixed ...$documents The input document expressions.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.6
     */
    public function mergeObjects(mixed ...$documents): FunctionExpression
    {
        return new FunctionExpression('$mergeObjects', $documents);
    }

    /**
     * Returns the median of numeric values (`$median`).
     *
     * @param mixed $input The numeric input expression.
     * @param string $method The calculation method (`approximate`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 7.0
     */
    public function median(mixed $input, string $method = 'approximate'): FunctionExpression
    {
        return new FunctionExpression('$median', [[
            'input' => $input,
            'method' => $method,
        ]]);
    }

    /**
     * Returns percentiles of numeric values (`$percentile`).
     *
     * @param mixed $input The numeric input expression.
     * @param mixed $p The percentile values (0.0 to 1.0).
     * @param string $method The calculation method (`approximate`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 7.0
     */
    public function percentile(mixed $input, mixed $p, string $method = 'approximate'): FunctionExpression
    {
        return new FunctionExpression('$percentile', [[
            'input' => $input,
            'p' => $p,
            'method' => $method,
        ]]);
    }

    /**
     * Returns the top element within a group by sort order (`$top`).
     *
     * @param mixed $output The output expression per group element.
     * @param array<string, int|string> $sortBy The sort order, as in `$sort`.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function top(mixed $output, array $sortBy): FunctionExpression
    {
        return new FunctionExpression('$top', [[
            'sortBy' => $sortBy,
            'output' => $output,
        ]]);
    }

    /**
     * Returns the top `n` elements within a group by sort order (`$topN`).
     *
     * @param mixed $n The number of results per group.
     * @param array<string, int|string> $sortBy The sort order, as in `$sort`.
     * @param mixed $output The output expression per group element.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function topN(mixed $n, array $sortBy, mixed $output): FunctionExpression
    {
        return new FunctionExpression('$topN', [[
            'n' => $n,
            'sortBy' => $sortBy,
            'output' => $output,
        ]]);
    }

    /**
     * Returns the bottom element within a group by sort order (`$bottom`).
     *
     * @param mixed $output The output expression per group element.
     * @param array<string, int|string> $sortBy The sort order, as in `$sort`.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function bottom(mixed $output, array $sortBy): FunctionExpression
    {
        return new FunctionExpression('$bottom', [[
            'sortBy' => $sortBy,
            'output' => $output,
        ]]);
    }

    /**
     * Returns the bottom `n` elements within a group by sort order (`$bottomN`).
     *
     * @param mixed $n The number of results per group.
     * @param array<string, int|string> $sortBy The sort order, as in `$sort`.
     * @param mixed $output The output expression per group element.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.2
     */
    public function bottomN(mixed $n, array $sortBy, mixed $output): FunctionExpression
    {
        return new FunctionExpression('$bottomN', [[
            'n' => $n,
            'sortBy' => $sortBy,
            'output' => $output,
        ]]);
    }

    /**
     * Returns the population covariance of two expressions (`$covariancePop`).
     *
     * @param mixed $first The first numeric expression.
     * @param mixed $second The second numeric expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function covariancePop(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$covariancePop', [$first, $second]);
    }

    /**
     * Returns the sample covariance of two expressions (`$covarianceSamp`).
     *
     * @param mixed $first The first numeric expression.
     * @param mixed $second The second numeric expression.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function covarianceSamp(mixed $first, mixed $second): FunctionExpression
    {
        return new FunctionExpression('$covarianceSamp', [$first, $second]);
    }

    /**
     * Defines a custom accumulator with JavaScript functions (`$accumulator`).
     *
     * @param mixed $init The init function (Code or string).
     * @param mixed $accumulate The accumulate function (Code or string).
     * @param list<mixed> $accumulateArgs The arguments passed to accumulate.
     * @param mixed $merge The merge function (Code or string).
     * @param list<mixed>|null $initArgs The arguments passed to init.
     * @param mixed|null $finalize The optional finalize function.
     * @param string $lang The language (defaults to `'js'`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function accumulator(
        mixed $init,
        mixed $accumulate,
        array $accumulateArgs,
        mixed $merge,
        ?array $initArgs = null,
        mixed $finalize = null,
        string $lang = 'js',
    ): FunctionExpression {
        $spec = ['init' => $init];
        if ($initArgs !== null) {
            $spec['initArgs'] = $initArgs;
        }

        $spec['accumulate'] = $accumulate;
        $spec['accumulateArgs'] = $accumulateArgs;
        $spec['merge'] = $merge;
        if ($finalize !== null) {
            $spec['finalize'] = $finalize;
        }

        $spec['lang'] = $lang;

        return new FunctionExpression('$accumulator', [$spec]);
    }

    /**
     * Defines a custom aggregation function in JavaScript (`$function`).
     *
     * Named `functionOperator` because `function` is a reserved word.
     *
     * The body executes server-side; never build it from user-controlled
     * data (code-execution surface, same as any verbatim/raw expression).
     *
     * @param mixed $body The function body (Code or string).
     * @param list<mixed> $args The arguments passed to the function.
     * @param string $lang The language (defaults to `'js'`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 4.4
     */
    public function functionOperator(mixed $body, array $args, string $lang = 'js'): FunctionExpression
    {
        return new FunctionExpression('$function', [[
            'body' => $body,
            'args' => $args,
            'lang' => $lang,
        ]]);
    }

    /**
     * Defines variables for a subexpression (`$let`).
     *
     * @param array<string, mixed> $vars The variable assignments.
     * @param mixed $in The subexpression using the variables.
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function let(array $vars, mixed $in): FunctionExpression
    {
        return new FunctionExpression('$let', [[
            'vars' => $vars,
            'in' => $in,
        ]]);
    }

    /**
     * Accesses per-document aggregation metadata (`$meta`).
     *
     * @param string $keyword The metadata keyword (`textScore`, `indexKey`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 3.2
     */
    public function meta(string $keyword): FunctionExpression
    {
        return new FunctionExpression('$meta', [$keyword]);
    }

    /**
     * Adds, updates, or removes a field of a document (`$setField`).
     *
     * @param mixed $field The field path expression.
     * @param mixed $value The value to assign.
     * @param mixed|null $input The optional input document (defaults to `$$ROOT`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function setField(mixed $field, mixed $value, mixed $input = null): FunctionExpression
    {
        return new FunctionExpression('$setField', [[
            'field' => $field,
            'input' => $input ?? '$$ROOT',
            'value' => $value,
        ]]);
    }

    /**
     * Removes a field of a document (`$unsetField`).
     *
     * An alias for `$setField` with `$$REMOVE`. Useful for field names that
     * contain periods (`.`) or start with a dollar sign (`$`).
     *
     * @param mixed $field The field path expression.
     * @param mixed|null $input The optional input document (defaults to `$$ROOT`).
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     * @since MongoDB 5.0
     */
    public function unsetField(mixed $field, mixed $input = null): FunctionExpression
    {
        return new FunctionExpression('$unsetField', [[
            'field' => $field,
            'input' => $input ?? '$$ROOT',
        ]]);
    }

    /**
     * Builds an arbitrary operator expression.
     *
     * @param string $name The operator name (with or without the leading `$`)
     * @param list<mixed> $params The operator arguments
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function aggregate(string $name, array $params = []): FunctionExpression
    {
        return new FunctionExpression($name, $params);
    }

    /**
     * Builds an expression for any other operator.
     *
     * @param string $name The operator name
     * @param list<mixed> $args The operator arguments
     * @return \Crustum\Mongo\Database\Expression\FunctionExpression
     */
    public function __call(string $name, array $args): FunctionExpression
    {
        return new FunctionExpression($name, $args);
    }

    /**
     * Normalizes a bare field name to a `$field` aggregation path.
     *
     * @param mixed $expression The field path or expression.
     * @return mixed
     */
    protected function fieldPath(mixed $expression): mixed
    {
        if (!is_string($expression)) {
            return $expression;
        }

        if (str_starts_with($expression, '$')) {
            return $expression;
        }

        return '$' . $expression;
    }
}
