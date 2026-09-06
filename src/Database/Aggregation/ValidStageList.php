<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

/**
 * Known aggregation pipeline stage operators.
 *
 * The single allow-list used by the pipeline compiler to reject unknown
 * stage names at build time instead of failing on the server.
 */
final class ValidStageList
{
    /**
     * Every stage operator accepted by the pipeline compiler.
     *
     * @var list<string>
     */
    public const array STAGES = [
        '$addFields',
        '$bucket',
        '$bucketAuto',
        '$changeStream',
        '$changeStreamSplitLargeEvent',
        '$collStats',
        '$count',
        '$currentOp',
        '$densify',
        '$documents',
        '$facet',
        '$fill',
        '$geoNear',
        '$graphLookup',
        '$group',
        '$indexStats',
        '$limit',
        '$listLocalSessions',
        '$listSampledQueries',
        '$listSearchIndexes',
        '$listSessions',
        '$lookup',
        '$match',
        '$merge',
        '$out',
        '$planCacheStats',
        '$project',
        '$redact',
        '$replaceRoot',
        '$replaceWith',
        '$sample',
        '$search',
        '$searchMeta',
        '$set',
        '$setWindowFields',
        '$shardedDataDistribution',
        '$skip',
        '$sort',
        '$sortByCount',
        '$unionWith',
        '$unset',
        '$unwind',
        '$vectorSearch',
    ];

    /**
     * Private constructor; this class is a static catalog.
     */
    private function __construct()
    {
    }

    /**
     * Whether the given operator is a known pipeline stage.
     *
     * @param string $operator The stage operator (e.g. '$match').
     * @return bool
     */
    public static function contains(string $operator): bool
    {
        return in_array($operator, self::STAGES, true);
    }
}
