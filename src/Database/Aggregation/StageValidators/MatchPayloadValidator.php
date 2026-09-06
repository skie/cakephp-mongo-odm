<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$match` stage.
 *
 * The body must be a non-empty condition document.
 */
final class MatchPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$match` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload) || $payload === []) {
            return 'The payload is not valid.';
        }

        return null;
    }
}
