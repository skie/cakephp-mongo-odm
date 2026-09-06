<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

/**
 * Pipeline stages that may appear at most once.
 *
 * A pipeline containing one of these operators twice is rejected at build
 * time; the server would reject it at execution time.
 */
final class NonDuplicableStageList
{
    /**
     * Stage operators allowed at most once per pipeline.
     *
     * @var list<string>
     */
    public const array STAGES = [
        '$changeStream',
        '$changeStreamSplitLargeEvent',
        '$geoNear',
        '$merge',
        '$out',
    ];

    /**
     * Private constructor; this class is a static catalog.
     */
    private function __construct()
    {
    }

    /**
     * Whether the given operator is restricted to a single occurrence.
     *
     * @param string $operator The stage operator (e.g. '$out').
     * @return bool
     */
    public static function contains(string $operator): bool
    {
        return in_array($operator, self::STAGES, true);
    }
}
