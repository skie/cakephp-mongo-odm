<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$collStats` stage.
 *
 * An empty specification is accepted and requests the default statistics.
 */
final class CollStatsPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Validates a compiled `$collStats` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return 'Invalid empty payload.';
        }

        return null;
    }
}
