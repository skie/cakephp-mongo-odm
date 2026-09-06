<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$count` stage.
 *
 * The body is the output field name: a non-empty string that neither starts
 * with `$` nor contains `.`.
 */
final class CountPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$count` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_string($payload) || str_replace(' ', '', $payload) === '') {
            return 'The value must be a non-empty string.';
        }

        if (str_starts_with($payload, '$')) {
            return 'The value must not start with $.';
        }

        if (str_contains($payload, '.')) {
            return 'The value must not contain the . character.';
        }

        return null;
    }
}
