<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$geoNear` stage.
 *
 * The `near` and `distanceField` properties are required.
 */
final class GeoNearPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$geoNear` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload) || !isset($payload['near']) || !isset($payload['distanceField'])) {
            return 'The near and the distanceField properties are required.';
        }

        return null;
    }
}
