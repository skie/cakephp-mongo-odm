<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$sort` stage.
 *
 * The body must be a non-empty field document, and every value must be a
 * `1` or `-1` direction or a `$meta` expression.
 */
final class SortPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$sort` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return 'The payload is not valid.';
        }

        if ($payload === []) {
            return 'No fields have been added.';
        }

        if (array_is_list($payload)) {
            return 'The payload is not valid.';
        }

        $unexpected = [];
        foreach ($payload as $value) {
            if ((is_int($value) || is_float($value)) && ((float)$value === 1.0 || (float)$value === -1.0)) {
                continue;
            }

            if (is_array($value) && !empty($value['$meta'])) {
                continue;
            }

            $unexpected[] = $value;
        }

        if ($unexpected !== []) {
            return sprintf(
                'One or more values are not valid. %s...',
                implode(', ', array_map(self::renderValue(...), $unexpected)),
            );
        }

        return null;
    }

    /**
     * Renders an unexpected sort value for the error message.
     *
     * @param mixed $value The unexpected value.
     * @return string
     */
    private static function renderValue(mixed $value): string
    {
        if (is_array($value)) {
            return (string)json_encode($value);
        }

        if (is_scalar($value) || $value === null) {
            return var_export($value, true);
        }

        return get_debug_type($value);
    }
}
