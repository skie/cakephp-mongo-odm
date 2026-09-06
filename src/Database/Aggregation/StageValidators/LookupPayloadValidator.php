<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$lookup` stage.
 *
 * The `from` and `as` properties are always required. When either
 * `localField` or `foreignField` is present, both become required for the
 * equality form.
 */
final class LookupPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$lookup` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return 'The from and as properties are required';
        }

        $from = $payload['from'] ?? null;
        $as = $payload['as'] ?? null;
        if (!$from && !$as) {
            return 'The from and as properties are required';
        }

        if (!$from) {
            return 'The from property is required';
        }

        if (!$as) {
            return 'The as property is required';
        }

        $localField = $payload['localField'] ?? null;
        $foreignField = $payload['foreignField'] ?? null;
        if ($localField || $foreignField) {
            if (!$localField) {
                return 'The localField property is required when foreignField is specified.';
            }

            if (!$foreignField) {
                return 'The foreignField property is required when localfield is specified.';
            }
        }

        return null;
    }
}
