<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

/**
 * Validates the compiled body of a `$bucketAuto` stage.
 *
 * The `groupBy` and `buckets` properties are required, `buckets` must be a
 * positive number, and `granularity` must be a known value when present.
 */
final class BucketAutoPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Accepted granularity values.
     *
     * @var list<string>
     */
    private const array GRANULARITIES = [
        'R5',
        'R10',
        'R20',
        'R40',
        'R80',
        '1-2-5',
        'E6',
        'E12',
        'E24',
        'E48',
        'E96',
        'E192',
        'POWERSOF2',
    ];

    /**
     * Validates a compiled `$bucketAuto` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload)) {
            return 'The groupBy and buckets properties are required.';
        }

        $hasGroupBy = isset($payload['groupBy']);
        $hasBuckets = isset($payload['buckets']);
        if (!$hasGroupBy && !$hasBuckets) {
            return 'The groupBy and buckets properties are required.';
        }

        if (!$hasGroupBy) {
            return 'The groupBy property is required.';
        }

        if (!$hasBuckets) {
            return 'The buckets property is required.';
        }

        $buckets = $payload['buckets'];
        if ((!is_int($buckets) && !is_float($buckets)) || $buckets < 1) {
            return 'The buckets value is not valid. You must specify a positive 32-bit integer.';
        }

        $granularity = $payload['granularity'] ?? null;
        if ($granularity !== null && !in_array($granularity, self::GRANULARITIES, true)) {
            return sprintf(
                'The granularity value is not valid. ' .
                'You must specify one of these possible values: %s.',
                implode(' | ', self::GRANULARITIES),
            );
        }

        return null;
    }
}
