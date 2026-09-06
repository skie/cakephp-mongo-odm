<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

use Crustum\Mongo\Database\Aggregation\Stage\RawStage;
use Crustum\Mongo\Database\Aggregation\Stage\Stage;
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

/**
 * Ordered list of aggregation pipeline stages.
 *
 * Owns the stage list and compiles it to the Mongo wire format in a single
 * canonical loop. Each stage owns its own configuration and compiles itself
 * via `Stage::getExpression()`.
 *
 * Mirrors Doctrine's `Aggregation\Builder::$stages` list, extracted into its
 * own class so list ordering, per-stage config, and compilation stay separate.
 */
class Pipeline
{
    /**
     * The ordered stages.
     *
     * @var list<\Crustum\Mongo\Database\Aggregation\Stage\Stage>
     */
    private array $stages = [];

    /**
     * Stage operators with a payload validator, mapped to the validator class.
     *
     * Stages without an entry stay unchecked by design.
     *
     * @var array<string, class-string<\Crustum\Mongo\Database\Aggregation\StageValidators\StagePayloadValidatorInterface>>
     */
    private const array VALIDATORS = [
        '$addFields' => AddFieldsPayloadValidator::class,
        '$bucket' => BucketPayloadValidator::class,
        '$bucketAuto' => BucketAutoPayloadValidator::class,
        '$collStats' => CollStatsPayloadValidator::class,
        '$count' => CountPayloadValidator::class,
        '$facet' => FacetPayloadValidator::class,
        '$geoNear' => GeoNearPayloadValidator::class,
        '$lookup' => LookupPayloadValidator::class,
        '$match' => MatchPayloadValidator::class,
        '$project' => ProjectPayloadValidator::class,
        '$set' => SetPayloadValidator::class,
        '$sort' => SortPayloadValidator::class,
    ];

    /**
     * Append a stage and return it for chaining.
     *
     * @template T of \Crustum\Mongo\Database\Aggregation\Stage\Stage
     * @param T $stage The stage to append.
     * @return T The appended stage.
     */
    public function addStage(Stage $stage): Stage
    {
        $this->stages[] = $stage;

        return $stage;
    }

    /**
     * Returns the ordered stages.
     *
     * @return list<\Crustum\Mongo\Database\Aggregation\Stage\Stage>
     */
    public function getStages(): array
    {
        return $this->stages;
    }

    /**
     * Compile every stage to the Mongo aggregation wire format.
     *
     * Runs the build-time validation pass over the compiled stages before
     * returning them.
     *
     * @return list<array<string, mixed>>
     * @throws \Crustum\Mongo\Database\Aggregation\PipelineException When any stage is invalid.
     */
    public function compile(): array
    {
        $result = [];
        foreach ($this->stages as $stage) {
            $result[] = $stage->getExpression();
        }

        $this->assertValid($result);

        return $result;
    }

    /**
     * Runs the build-time validation pass over compiled stages.
     *
     * Every compiled stage key must be a known operator, non-duplicable
     * stages may appear at most once, and stages with a payload validator
     * must satisfy its shape checks. Raw stages bypass payload checks while
     * staying subject to the known-name check. All failures aggregate into
     * one exception carrying the stage index of each failure.
     *
     * @param list<array<string, mixed>> $compiled The compiled stages.
     * @return void
     * @throws \Crustum\Mongo\Database\Aggregation\PipelineException When any stage is invalid.
     */
    private function assertValid(array $compiled): void
    {
        $errors = [];
        $seen = [];
        foreach ($this->stages as $index => $stage) {
            $expression = $compiled[$index];
            $operator = array_key_first($expression);
            if (!is_string($operator) || !ValidStageList::contains($operator)) {
                $received = is_string($operator) ? $operator : get_debug_type($operator);
                $errors[] = sprintf('Stage #%d (%s): Unexpected stage name. Received: %s', $index, $received, $received);

                continue;
            }

            $payload = $expression[$operator];
            if (in_array($payload, [null, false, ''], true)) {
                $errors[] = sprintf('Stage #%d (%s): The %s stage value is not valid.', $index, $operator, $operator);

                continue;
            }

            if (NonDuplicableStageList::contains($operator)) {
                if (isset($seen[$operator])) {
                    $errors[] = sprintf(
                        'Stage #%d (%s): The %s stage must not be duplicated.',
                        $index,
                        $operator,
                        $operator,
                    );

                    continue;
                }

                $seen[$operator] = true;
            }

            if ($stage instanceof RawStage) {
                continue;
            }

            $validator = self::VALIDATORS[$operator] ?? null;
            if ($validator === null) {
                continue;
            }

            $message = $validator::validate($payload);
            if ($message !== null) {
                $errors[] = sprintf('Stage #%d (%s): Invalid %s stage value. %s', $index, $operator, $operator, $message);
            }
        }

        if ($errors !== []) {
            throw new PipelineException(sprintf('Pipeline validation failed: %s', implode("\n", $errors)));
        }
    }
}
