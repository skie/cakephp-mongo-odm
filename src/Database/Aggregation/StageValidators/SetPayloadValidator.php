<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$set` stage.
 *
 * The body must be a non-empty field document; a bare list is rejected.
 */
final class SetPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$set` body.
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

        return null;
    }
}
