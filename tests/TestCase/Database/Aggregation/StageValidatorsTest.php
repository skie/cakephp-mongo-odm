<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\StageValidators\AddFieldsPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\BucketAutoPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\BucketPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\CollStatsPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\CountPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\FacetPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\GeoNearPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\LookupPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\MatchPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\ProjectPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\SetPayloadValidator;
use Crustum\Mongo\Database\Aggregation\StageValidators\SortPayloadValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Direct shape tables for every stage payload validator.
 */
#[CoversClass(AddFieldsPayloadValidator::class)]
#[CoversClass(BucketAutoPayloadValidator::class)]
#[CoversClass(BucketPayloadValidator::class)]
#[CoversClass(CollStatsPayloadValidator::class)]
#[CoversClass(CountPayloadValidator::class)]
#[CoversClass(FacetPayloadValidator::class)]
#[CoversClass(GeoNearPayloadValidator::class)]
#[CoversClass(LookupPayloadValidator::class)]
#[CoversClass(MatchPayloadValidator::class)]
#[CoversClass(ProjectPayloadValidator::class)]
#[CoversClass(SetPayloadValidator::class)]
#[CoversClass(SortPayloadValidator::class)]
class StageValidatorsTest extends TestCase
{
    /**
     * Test `$addFields` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('addFieldsProvider')]
    public function testAddFields(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, AddFieldsPayloadValidator::validate($payload));
    }

    /**
     * Provides `$addFields` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function addFieldsProvider(): array
    {
        return [
            'empty' => [[], 'No fields have been added.'],
            'valid' => [['tests' => 'unit'], null],
            'bare list' => [[['tests' => 'unit']], 'The payload is not valid.'],
            'string' => ['unit', 'The payload is not valid.'],
        ];
    }

    /**
     * Test `$project` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('projectProvider')]
    public function testProject(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, ProjectPayloadValidator::validate($payload));
    }

    /**
     * Provides `$project` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function projectProvider(): array
    {
        return [
            'empty' => [[], 'No fields have been added.'],
            'valid' => [['tests' => 'unit'], null],
            'bare list' => [[['tests' => 'unit']], 'The payload is not valid.'],
            'string' => ['unit', 'The payload is not valid.'],
        ];
    }

    /**
     * Test `$set` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('setProvider')]
    public function testSet(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, SetPayloadValidator::validate($payload));
    }

    /**
     * Provides `$set` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function setProvider(): array
    {
        return [
            'empty' => [[], 'No fields have been added.'],
            'valid' => [['tests' => 'unit'], null],
            'bare list' => [[['tests' => 'unit']], 'The payload is not valid.'],
            'string' => ['unit', 'The payload is not valid.'],
        ];
    }

    /**
     * Test `$bucket` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('bucketProvider')]
    public function testBucket(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, BucketPayloadValidator::validate($payload));
    }

    /**
     * Provides `$bucket` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function bucketProvider(): array
    {
        return [
            'empty' => [[], 'The groupBy and boundaries properties are required.'],
            'groupBy only' => [
                ['groupBy' => '$x'],
                'The boundaries property is required.',
            ],
            'boundaries only' => [
                ['boundaries' => []],
                'The groupBy property is required.',
            ],
            'single boundary' => [
                ['groupBy' => '$x', 'boundaries' => [1]],
                'The boundaries value is not valid. You must specify at least two boundaries.',
            ],
            'non-array boundaries' => [
                ['groupBy' => '$x', 'boundaries' => 'nope'],
                'The boundaries value is not valid. You must specify at least two boundaries.',
            ],
            'valid' => [
                ['groupBy' => '$x', 'boundaries' => [1, 2]],
                null,
            ],
        ];
    }

    /**
     * Test `$bucketAuto` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('bucketAutoProvider')]
    public function testBucketAuto(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, BucketAutoPayloadValidator::validate($payload));
    }

    /**
     * Provides `$bucketAuto` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function bucketAutoProvider(): array
    {
        return [
            'empty' => [[], 'The groupBy and buckets properties are required.'],
            'groupBy only' => [
                ['groupBy' => '$x'],
                'The buckets property is required.',
            ],
            'buckets only' => [
                ['buckets' => 1],
                'The groupBy property is required.',
            ],
            'zero buckets' => [
                ['groupBy' => '$x', 'buckets' => 0],
                'The buckets value is not valid. You must specify a positive 32-bit integer.',
            ],
            'string buckets' => [
                ['groupBy' => '$x', 'buckets' => '5'],
                'The buckets value is not valid. You must specify a positive 32-bit integer.',
            ],
            'float buckets' => [
                ['groupBy' => '$x', 'buckets' => 1.5],
                'The buckets value is not valid. You must specify a positive 32-bit integer.',
            ],
            'bad granularity' => [
                ['groupBy' => '$x', 'buckets' => 2, 'granularity' => 'ABC'],
                'The granularity value is not valid. You must specify one of these possible values: ' .
                'R5 | R10 | R20 | R40 | R80 | 1-2-5 | E6 | E12 | E24 | E48 | E96 | E192 | POWERSOF2.',
            ],
            'valid' => [
                ['groupBy' => '$x', 'buckets' => 1],
                null,
            ],
            'valid granularity' => [
                ['groupBy' => '$x', 'buckets' => 2, 'granularity' => 'R5'],
                null,
            ],
        ];
    }

    /**
     * Test `$collStats` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('collStatsProvider')]
    public function testCollStats(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, CollStatsPayloadValidator::validate($payload));
    }

    /**
     * Provides `$collStats` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function collStatsProvider(): array
    {
        return [
            'empty accepted' => [[], null],
            'valid' => [
                ['latencyStats' => ['histograms' => true], 'storageStats' => ['scale' => 10]],
                null,
            ],
            'non-array' => ['unit', 'Invalid empty payload.'],
        ];
    }

    /**
     * Test `$count` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('countProvider')]
    public function testCount(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, CountPayloadValidator::validate($payload));
    }

    /**
     * Provides `$count` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function countProvider(): array
    {
        return [
            'blank' => ['  ', 'The value must be a non-empty string.'],
            'dollar prefix' => ['$tests', 'The value must not start with $.'],
            'dotted' => ['unit.tests', 'The value must not contain the . character.'],
            'valid' => ['unit', null],
        ];
    }

    /**
     * Test `$facet` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('facetProvider')]
    public function testFacet(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, FacetPayloadValidator::validate($payload));
    }

    /**
     * Provides `$facet` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function facetProvider(): array
    {
        return [
            'empty' => [
                [],
                'You must specify at least one output field with its sub-pipeline.',
            ],
            'non-array branch' => [
                ['out1' => ['tests' => 'unit']],
                'The out1 pipeline is not valid.',
            ],
            'non-array branches' => [
                ['out1multi1' => ['tests' => 'unit'], 'out1multi2' => ['tests' => 'unit']],
                'The out1multi1 | out1multi2 pipelines are not valid.',
            ],
            'unknown stage' => [
                ['out2' => [['$tests' => 'unit']]],
                'The out2 contains invalid stage(s): $tests.',
            ],
            'unknown stages multi' => [
                [
                    'out2multi1' => [['$tests' => 'unit'], ['$name' => 'toto']],
                    'out2multi2' => [['$tests' => 'unit']],
                ],
                'The out2multi1 contains invalid stage(s): $tests, $name.' . "\n" .
                'The out2multi2 contains invalid stage(s): $tests.',
            ],
            'incompatible stage' => [
                ['out3' => [['$facet' => 'unit']]],
                'The out3 output contains one or more incompatible stages.',
            ],
            'incompatible stages multi' => [
                ['out3multi1' => [['$facet' => 'unit']], 'out3multi2' => [['$merge' => 'unit']]],
                'The out3multi1 | out3multi2 outputs contains one or more incompatible stages.',
            ],
            'valid' => [
                ['out4' => [['$count' => 'unit']]],
                null,
            ],
        ];
    }

    /**
     * Test `$geoNear` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('geoNearProvider')]
    public function testGeoNear(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, GeoNearPayloadValidator::validate($payload));
    }

    /**
     * Provides `$geoNear` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function geoNearProvider(): array
    {
        return [
            'empty' => [[], 'The near and the distanceField properties are required.'],
            'near only' => [
                ['near' => [1.0, 2.0]],
                'The near and the distanceField properties are required.',
            ],
            'valid' => [
                ['near' => [1.0, 2.0], 'distanceField' => 'tests'],
                null,
            ],
        ];
    }

    /**
     * Test `$lookup` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('lookupProvider')]
    public function testLookup(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, LookupPayloadValidator::validate($payload));
    }

    /**
     * Provides `$lookup` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function lookupProvider(): array
    {
        return [
            'neither' => [
                ['name' => 't'],
                'The from and as properties are required',
            ],
            'as only' => [
                ['as' => 't'],
                'The from property is required',
            ],
            'from only' => [
                ['from' => 't'],
                'The as property is required',
            ],
            'simple' => [
                ['from' => 'u', 'as' => 't'],
                null,
            ],
            'local without foreign' => [
                ['from' => 'u', 'as' => 't', 'localField' => 'n'],
                'The foreignField property is required when localfield is specified.',
            ],
            'foreign without local' => [
                ['from' => 'u', 'as' => 't', 'foreignField' => 'n'],
                'The localField property is required when foreignField is specified.',
            ],
            'equality' => [
                ['from' => 'u', 'as' => 't', 'localField' => 'n', 'foreignField' => 'n'],
                null,
            ],
        ];
    }

    /**
     * Test `$match` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('matchProvider')]
    public function testMatch(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, MatchPayloadValidator::validate($payload));
    }

    /**
     * Provides `$match` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function matchProvider(): array
    {
        return [
            'empty' => [[], 'The payload is not valid.'],
            'valid' => [['id' => 1], null],
        ];
    }

    /**
     * Test `$sort` payload shapes.
     *
     * @param mixed $payload The payload.
     * @param string|null $expected The expected message, null when valid.
     * @return void
     */
    #[DataProvider('sortProvider')]
    public function testSort(mixed $payload, ?string $expected): void
    {
        $this->assertSame($expected, SortPayloadValidator::validate($payload));
    }

    /**
     * Provides `$sort` payload shapes.
     *
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function sortProvider(): array
    {
        return [
            'empty' => [[], 'No fields have been added.'],
            'bare list' => [[['tests' => 'unit']], 'The payload is not valid.'],
            'invalid value' => [
                ['tests' => 'unit'],
                "One or more values are not valid. 'unit'...",
            ],
            'empty meta' => [
                ['tests' => ['$meta' => '']],
                'One or more values are not valid. {"$meta":""}...',
            ],
            'ascending' => [['tests' => 1], null],
            'descending' => [['tests' => -1], null],
            'meta' => [['tests' => ['$meta' => 'textScore']], null],
        ];
    }
}
