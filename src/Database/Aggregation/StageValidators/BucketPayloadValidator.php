<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$bucket` stage.
 *
 * The `groupBy` and `boundaries` properties are required, and at least two
 * boundaries must be given.
 */
final class BucketPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$bucket` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return 'The groupBy and boundaries properties are required.';
        }

        $hasGroupBy = isset($payload['groupBy']);
        $hasBoundaries = isset($payload['boundaries']);
        if (!$hasGroupBy && !$hasBoundaries) {
            return 'The groupBy and boundaries properties are required.';
        }

        if (!$hasGroupBy) {
            return 'The groupBy property is required.';
        }

        if (!$hasBoundaries) {
            return 'The boundaries property is required.';
        }

        $boundaries = $payload['boundaries'];
        if (!is_array($boundaries) || count($boundaries) < 2) {
            return 'The boundaries value is not valid. You must specify at least two boundaries.';
        }

        return null;
    }
}
