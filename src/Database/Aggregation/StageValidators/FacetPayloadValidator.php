<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\StageValidators;

use Crustum\Mongo\Database\Aggregation\ValidStageList;

/**
 * Validates the compiled body of a `$facet` stage.
 *
 * Every output field must hold a sub-pipeline list, every nested stage name
 * must be known, and stages that cannot run inside a facet sub-pipeline are
 * rejected.
 */
final class FacetPayloadValidator implements StagePayloadValidatorInterface
{
    /**
     * Stages that cannot appear inside a facet sub-pipeline.
     *
     * @var list<string>
     */
    private const array INCOMPATIBLE_STAGES = [
        '$collStats',
        '$facet',
        '$geoNear',
        '$indexStats',
        '$out',
        '$merge',
        '$planCacheStats',
    ];

    /**
     * Validates a compiled `$facet` body.
     *
     * @param mixed $payload The compiled stage body.
     * @return string|null Error message, or null when the body is valid.
     */
    public static function validate(mixed $payload): ?string
    {
        if (!is_array($payload) || $payload === []) {
            return 'You must specify at least one output field with its sub-pipeline.';
        }

        $invalid = [];
        foreach ($payload as $name => $subPipeline) {
            if (!is_array($subPipeline) || !array_is_list($subPipeline)) {
                $invalid[] = (string)$name;
            }
        }

        if ($invalid !== []) {
            $names = implode(' | ', $invalid);
            if (count($invalid) > 1) {
                return sprintf('The %s pipelines are not valid.', $names);
            }

            return sprintf('The %s pipeline is not valid.', $names);
        }

        $pipelineErrors = [];
        foreach ($payload as $name => $subPipeline) {
            $unknown = [];
            foreach ($subPipeline as $stage) {
                if (!is_array($stage)) {
                    continue;
                }

                $stageName = (string)array_key_first($stage);
                if (!ValidStageList::contains($stageName)) {
                    $unknown[] = $stageName;
                }
            }

            if ($unknown !== []) {
                $pipelineErrors[] = sprintf(
                    'The %s contains invalid stage(s): %s.',
                    (string)$name,
                    implode(', ', $unknown),
                );
            }
        }

        if ($pipelineErrors !== []) {
            return implode("\n", $pipelineErrors);
        }

        $incompatible = [];
        foreach ($payload as $name => $subPipeline) {
            foreach ($subPipeline as $stage) {
                if (!is_array($stage)) {
                    continue;
                }

                if (in_array((string)array_key_first($stage), self::INCOMPATIBLE_STAGES, true)) {
                    $incompatible[] = (string)$name;

                    break;
                }
            }
        }

        if ($incompatible !== []) {
            return sprintf(
                'The %s output%s contains one or more incompatible stages.',
                implode(' | ', $incompatible),
                count($incompatible) > 1 ? 's' : '',
            );
        }

        return null;
    }
}
