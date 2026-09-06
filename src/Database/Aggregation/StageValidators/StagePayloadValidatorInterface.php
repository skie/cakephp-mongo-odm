<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Contract for per-stage payload validators.
 *
 * Each validator checks the shape of one compiled stage body and returns an
 * error message, or null when the body is acceptable. Stages without a
 * validator stay unchecked by design.
 */
interface StagePayloadValidatorInterface
{
    /**
     * Validates a compiled stage body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string;
}
