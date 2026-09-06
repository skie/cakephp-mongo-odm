<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Aggregation;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Aggregation\AggregationBuilder;
use Crustum\Mongo\Database\Aggregation\Pipeline;
use Crustum\Mongo\Database\Aggregation\PipelineException;
use Crustum\Mongo\Database\Aggregation\Stage\AddFields;
use Crustum\Mongo\Database\Aggregation\Stage\Bucket;
use Crustum\Mongo\Database\Aggregation\Stage\BucketAuto;
use Crustum\Mongo\Database\Aggregation\Stage\CollStats;
use Crustum\Mongo\Database\Aggregation\Stage\Count;
use Crustum\Mongo\Database\Aggregation\Stage\Facet;
use Crustum\Mongo\Database\Aggregation\Stage\GeoNear;
use Crustum\Mongo\Database\Aggregation\Stage\Lookup;
use Crustum\Mongo\Database\Aggregation\Stage\MatchStage;
use Crustum\Mongo\Database\Aggregation\Stage\Merge;
use Crustum\Mongo\Database\Aggregation\Stage\Out;
use Crustum\Mongo\Database\Aggregation\Stage\Project;
use Crustum\Mongo\Database\Aggregation\Stage\RawStage;
use Crustum\Mongo\Database\Aggregation\Stage\Set;
use Crustum\Mongo\Database\Aggregation\Stage\Sort;
use Crustum\Mongo\Database\Aggregation\Stage\Stage;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Pipeline validation cases for every stage payload validator.
 *
 * Payload shapes that the typed stages cannot express (bare lists, string
 * payloads, partially missing keys) are covered against the validator
 * classes directly in `StageValidatorsTest`.
 */
#[CoversClass(Pipeline::class)]
class PipelineValidationTest extends TestCase
{
    /**
     * Compiles the pipeline, returning the exception message when it fails.
     *
     * @param \Crustum\Mongo\Database\Aggregation\Pipeline $pipeline The pipeline.
     * @return string The failure message.
     */
    private function compileMessage(Pipeline $pipeline): string
    {
        try {
            $pipeline->compile();
            $this->fail('Expected PipelineException was not thrown.');
        } catch (PipelineException $pipelineException) {
            return $pipelineException->getMessage();
        }
    }

    /**
     * Test an empty `$addFields` stage reports the missing-fields message.
     *
     * @return void
     */
    public function testAddFieldsEmpty(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new AddFields(new AggregationBuilder()));

        $this->assertStringContainsString(
            'Stage #0 ($addFields): Invalid $addFields stage value. No fields have been added.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test an empty `$project` stage reports the missing-fields message.
     *
     * @return void
     */
    public function testProjectEmpty(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Project(new AggregationBuilder(), []));

        $this->assertStringContainsString(
            'Stage #0 ($project): Invalid $project stage value. No fields have been added.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a bare-list `$project` body is rejected.
     *
     * @return void
     */
    public function testProjectBareList(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Project(new AggregationBuilder(), [['a' => 1]]));

        $this->assertStringContainsString(
            'Stage #0 ($project): Invalid $project stage value. The payload is not valid.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test an empty `$set` stage reports the missing-fields message.
     *
     * @return void
     */
    public function testSetEmpty(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Set(new AggregationBuilder()));

        $this->assertStringContainsString(
            'Stage #0 ($set): Invalid $set stage value. No fields have been added.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$bucket` stage with a single boundary is rejected.
     *
     * @return void
     */
    public function testBucketSingleBoundary(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Bucket(new AggregationBuilder(), '$x', [1]));

        $this->assertStringContainsString(
            'Stage #0 ($bucket): Invalid $bucket stage value. ' .
            'The boundaries value is not valid. You must specify at least two boundaries.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$bucketAuto` stage with zero buckets is rejected.
     *
     * @return void
     */
    public function testBucketAutoZeroBuckets(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new BucketAuto(new AggregationBuilder(), '$x', 0));

        $this->assertStringContainsString(
            'Stage #0 ($bucketAuto): Invalid $bucketAuto stage value. ' .
            'The buckets value is not valid. You must specify a positive 32-bit integer.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$bucketAuto` stage with an unknown granularity is rejected.
     *
     * @return void
     */
    public function testBucketAutoInvalidGranularity(): void
    {
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        $pipeline->addStage((new BucketAuto($builder, '$x', 2))->granularity('ABC'));

        $this->assertStringContainsString(
            'Stage #0 ($bucketAuto): Invalid $bucketAuto stage value. ' .
            'The granularity value is not valid.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$collStats` stage with statistics options compiles.
     *
     * @return void
     */
    public function testCollStatsPositive(): void
    {
        $builder = new AggregationBuilder();
        $stage = (new CollStats($builder))
            ->latencyStats(['histograms' => true])
            ->storageStats(['scale' => 10])
            ->showCount(true)
            ->queryExecStats([]);
        $pipeline = new Pipeline();
        $pipeline->addStage($stage);

        $this->assertSame(
            [
                [
                    '$collStats' => [
                        'latencyStats' => ['histograms' => true],
                        'storageStats' => ['scale' => 10],
                        'count' => true,
                        'queryExecStats' => [],
                    ],
                ],
            ],
            $pipeline->compile(),
        );
    }

    /**
     * Test an empty `$collStats` specification is accepted.
     *
     * @return void
     */
    public function testCollStatsEmptyAccepted(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new CollStats(new AggregationBuilder()));

        $this->assertSame([['$collStats' => []]], $pipeline->compile());
    }

    /**
     * Test a blank `$count` field name is rejected.
     *
     * @return void
     */
    public function testCountBlank(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Count(new AggregationBuilder(), '   '));

        $this->assertStringContainsString(
            'Stage #0 ($count): Invalid $count stage value. The value must be a non-empty string.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a dotted `$count` field name is rejected.
     *
     * @return void
     */
    public function testCountDotted(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Count(new AggregationBuilder(), 'a.b'));

        $this->assertStringContainsString(
            'Stage #0 ($count): Invalid $count stage value. The value must not contain the . character.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test an empty `$facet` stage is rejected.
     *
     * @return void
     */
    public function testFacetEmpty(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Facet(new AggregationBuilder()));

        $this->assertStringContainsString(
            'Stage #0 ($facet): Invalid $facet stage value. ' .
            'You must specify at least one output field with its sub-pipeline.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$facet` branch holding an incompatible stage is rejected.
     *
     * @return void
     */
    public function testFacetIncompatibleStage(): void
    {
        $builder = new AggregationBuilder();
        $subPipeline = new Pipeline();
        $subPipeline->addStage(new Out($builder, 'target'));

        $facet = new Facet($builder);
        $facet->addFacet('out3', $subPipeline);

        $pipeline = new Pipeline();
        $pipeline->addStage($facet);

        $this->assertStringContainsString(
            'Stage #0 ($facet): Invalid $facet stage value. ' .
            'The out3 output contains one or more incompatible stages.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$facet` stage with several incompatible branches lists every branch.
     *
     * @return void
     */
    public function testFacetIncompatibleStagesMulti(): void
    {
        $builder = new AggregationBuilder();
        $first = new Pipeline();
        $first->addStage(new Out($builder, 'target'));

        $second = new Pipeline();
        $second->addStage(new Merge($builder, 'other'));

        $facet = new Facet($builder);
        $facet->addFacet('out3multi1', $first);
        $facet->addFacet('out3multi2', $second);

        $pipeline = new Pipeline();
        $pipeline->addStage($facet);

        $this->assertStringContainsString(
            'The out3multi1 | out3multi2 outputs contains one or more incompatible stages.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$facet` stage with a `$count` branch compiles.
     *
     * @return void
     */
    public function testFacetPositive(): void
    {
        $builder = new AggregationBuilder();
        $facet = new Facet($builder);
        $facet->addFacet('out4', [['$count' => 'u']]);

        $pipeline = new Pipeline();
        $pipeline->addStage($facet);

        $this->assertSame(
            [['$facet' => ['out4' => [['$count' => 'u']]]]],
            $pipeline->compile(),
        );
    }

    /**
     * Test an unknown stage nested inside `$facet` is rejected by the sub-pipeline check.
     *
     * The nested names stay subject to validation with no bypass: a custom
     * stage that would pass at the top level through a raw stage still fails
     * inside a facet sub-pipeline.
     *
     * @return void
     */
    public function testFacetNestedUnknownStageRejected(): void
    {
        $builder = new AggregationBuilder();
        $facet = new Facet($builder);
        $facet->addFacet('out2', [['$tests' => 'u']]);

        $pipeline = new Pipeline();
        $pipeline->addStage($facet);

        $this->assertStringContainsString('Unexpected stage name', $this->compileMessage($pipeline));
        $this->assertStringContainsString('$tests', $this->compileMessage($pipeline));
    }

    /**
     * Test a `$geoNear` stage with both properties compiles.
     *
     * @return void
     */
    public function testGeoNearPositive(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new GeoNear(new AggregationBuilder(), [1.0, 2.0], 'distance'));

        $this->assertSame(
            [['$geoNear' => ['near' => [1.0, 2.0], 'distanceField' => 'distance']]],
            $pipeline->compile(),
        );
    }

    /**
     * Test a `$lookup` stage without an alias is rejected.
     *
     * @return void
     */
    public function testLookupMissingAs(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Lookup(new AggregationBuilder(), 't'));

        $this->assertStringContainsString(
            'Stage #0 ($lookup): Invalid $lookup stage value. The as property is required',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$lookup` stage with only a local field is rejected.
     *
     * @return void
     */
    public function testLookupMissingForeignField(): void
    {
        $builder = new AggregationBuilder();
        $stage = (new Lookup($builder, 'u'))->alias('t')->localField('n');
        $pipeline = new Pipeline();
        $pipeline->addStage($stage);

        $this->assertStringContainsString(
            'Stage #0 ($lookup): Invalid $lookup stage value. ' .
            'The foreignField property is required when localfield is specified.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a `$lookup` stage with only a foreign field is rejected.
     *
     * @return void
     */
    public function testLookupMissingLocalField(): void
    {
        $builder = new AggregationBuilder();
        $stage = (new Lookup($builder, 'u'))->alias('t')->foreignField('n');
        $pipeline = new Pipeline();
        $pipeline->addStage($stage);

        $this->assertStringContainsString(
            'Stage #0 ($lookup): Invalid $lookup stage value. ' .
            'The localField property is required when foreignField is specified.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test `$lookup` stages with valid shapes compile.
     *
     * @return void
     */
    public function testLookupPositives(): void
    {
        $builder = new AggregationBuilder();
        $simple = (new Lookup($builder, 'u'))->alias('t');
        $full = (new Lookup($builder, 'u'))->alias('t')->localField('n')->foreignField('n');

        $pipeline = new Pipeline();
        $pipeline->addStage($simple);

        $this->assertSame(
            [['$lookup' => ['from' => 'u', 'as' => 't']]],
            $pipeline->compile(),
        );

        $pipeline = new Pipeline();
        $pipeline->addStage($full);

        $this->assertSame(
            [['$lookup' => ['from' => 'u', 'as' => 't', 'localField' => 'n', 'foreignField' => 'n']]],
            $pipeline->compile(),
        );
    }

    /**
     * Test a `$match` stage with conditions compiles.
     *
     * @return void
     */
    public function testMatchPositive(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new MatchStage(new AggregationBuilder(), ['id' => 1]));

        $this->assertSame([['$match' => ['id' => 1]]], $pipeline->compile());
    }

    /**
     * Test a `$sort` stage with an invalid value reports the rendered value.
     *
     * @return void
     */
    public function testSortInvalidValue(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort(new AggregationBuilder(), ['t' => 'unit']));

        $this->assertStringContainsString(
            "Stage #0 (\$sort): Invalid \$sort stage value. One or more values are not valid. 'unit'...",
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a bare-list `$sort` body is rejected.
     *
     * @return void
     */
    public function testSortBareList(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort(new AggregationBuilder(), [['t' => 1]]));

        $this->assertStringContainsString(
            'Stage #0 ($sort): Invalid $sort stage value. The payload is not valid.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test `$sort` stages with valid directions compile.
     *
     * @return void
     */
    public function testSortPositives(): void
    {
        $builder = new AggregationBuilder();

        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort($builder, ['t' => 1]));
        $this->assertSame([['$sort' => ['t' => 1]]], $pipeline->compile());

        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort($builder, ['t' => -1]));
        $this->assertSame([['$sort' => ['t' => -1]]], $pipeline->compile());

        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort($builder, ['t' => ['$meta' => 'textScore']]));
        $this->assertSame(
            [['$sort' => ['t' => ['$meta' => 'textScore']]]],
            $pipeline->compile(),
        );
    }

    /**
     * Test `$sort` `$meta` values must be non-empty strings.
     *
     * @return void
     */
    public function testSortMetaMustBeNonEmpty(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort(new AggregationBuilder(), ['t' => ['$meta' => '']]));

        $this->assertStringContainsString(
            'Stage #0 ($sort): Invalid $sort stage value. One or more values are not valid.',
            $this->compileMessage($pipeline),
        );

        $pipeline = new Pipeline();
        $pipeline->addStage(new Sort(new AggregationBuilder(), ['t' => ['$meta' => null]]));

        $this->assertStringContainsString(
            'Stage #0 ($sort): Invalid $sort stage value. One or more values are not valid.',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a duplicated `$geoNear` stage is rejected.
     *
     * @return void
     */
    public function testDuplicateGeoNear(): void
    {
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        $pipeline->addStage(new GeoNear($builder, [1.0, 2.0], 'a'));
        $pipeline->addStage(new GeoNear($builder, [3.0, 4.0], 'b'));

        $message = $this->compileMessage($pipeline);
        $this->assertStringContainsString('Stage #1', $message);
        $this->assertStringContainsString('$geoNear', $message);
        $this->assertStringContainsString('must not be duplicated', $message);
    }

    /**
     * Test a duplicated `$merge` stage is rejected.
     *
     * @return void
     */
    public function testDuplicateMerge(): void
    {
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        $pipeline->addStage(new Merge($builder, 'a'));
        $pipeline->addStage(new Merge($builder, 'b'));

        $message = $this->compileMessage($pipeline);
        $this->assertStringContainsString('Stage #1', $message);
        $this->assertStringContainsString('$merge', $message);
        $this->assertStringContainsString('must not be duplicated', $message);
    }

    /**
     * Test falsy stage values are rejected before any payload check.
     *
     * @return void
     */
    public function testFalsyStageValues(): void
    {
        foreach ([null, false, ''] as $value) {
            $pipeline = new Pipeline();
            $pipeline->addStage($this->falsyStage($value));

            $this->assertStringContainsString(
                'Stage #0 ($match): The $match stage value is not valid.',
                $this->compileMessage($pipeline),
            );
        }
    }

    /**
     * Builds a stage compiling to a `$match` stage with a falsy body.
     *
     * @param mixed $value The falsy body.
     * @return \Crustum\Mongo\Database\Aggregation\Stage\Stage
     */
    private function falsyStage(mixed $value): Stage
    {
        return new class (new AggregationBuilder(), $value) extends Stage {
            /**
             * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The builder.
             * @param mixed $value The falsy body.
             */
            public function __construct(AggregationBuilder $builder, private mixed $value)
            {
                parent::__construct($builder);
            }

            /**
             * @return array<string, mixed>
             */
            public function getExpression(): array
            {
                return ['$match' => $this->value];
            }
        };
    }

    /**
     * Test several invalid stages aggregate into one exception with both indexes.
     *
     * @return void
     */
    public function testAggregatesCountAndSortErrors(): void
    {
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        $pipeline->addStage(new Count($builder, ' '));
        $pipeline->addStage(new Sort($builder, ['id' => 'date']));

        $message = $this->compileMessage($pipeline);
        $this->assertStringContainsString('Stage #0 ($count)', $message);
        $this->assertStringContainsString('Stage #1 ($sort)', $message);
        $this->assertStringContainsString('non-empty string', $message);
        $this->assertStringContainsString('One or more values are not valid', $message);
    }

    /**
     * Test an empty pipeline compiles to an empty list.
     *
     * An empty builder carries no stages to validate, so compilation returns
     * no wire stages instead of throwing.
     *
     * @return void
     */
    public function testEmptyPipelineCompilesToEmptyList(): void
    {
        $this->assertSame([], (new Pipeline())->compile());
    }

    /**
     * Test a stage key without any `$` prefix is rejected.
     *
     * @return void
     */
    public function testWhitelistNegativeWithoutDollar(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(RawStage::fromWire(new AggregationBuilder(), ['test' => []]));

        $this->assertStringContainsString(
            'Stage #0 (test): Unexpected stage name. Received: test',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test a raw stage with an unknown operator stays rejected.
     *
     * Raw stages bypass payload checks only; the known-name check always
     * applies, so there is no escape hatch for unknown stages.
     *
     * @return void
     */
    public function testRawStageUnknownOperatorRejected(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(RawStage::fromWire(new AggregationBuilder(), ['$nope' => ['x' => 1]]));

        $this->assertStringContainsString(
            'Stage #0 ($nope): Unexpected stage name. Received: $nope',
            $this->compileMessage($pipeline),
        );
    }

    /**
     * Test the aggregated error carries the exception prefix.
     *
     * @return void
     */
    public function testErrorMessagePrefix(): void
    {
        $pipeline = new Pipeline();
        $pipeline->addStage(new MatchStage(new AggregationBuilder(), []));

        $this->assertStringStartsWith('Pipeline validation failed: ', $this->compileMessage($pipeline));
    }

    /**
     * Test a duplicated `$out` stage reports the second stage index.
     *
     * @return void
     */
    public function testDuplicateOutReportsSecondIndex(): void
    {
        $builder = new AggregationBuilder();
        $pipeline = new Pipeline();
        $pipeline->addStage(new Out($builder, 'first'));
        $pipeline->addStage(new Out($builder, 'second'));

        $this->assertStringContainsString(
            'Stage #1 ($out)',
            $this->compileMessage($pipeline),
        );
    }
}
