<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation;

use InvalidArgumentException;

/**
 * Thrown when a pipeline fails build-time validation.
 *
 * Aggregates every stage failure (stage index plus message) into a single
 * exception so callers see the full error list instead of the first failure.
 */
class PipelineException extends InvalidArgumentException
{
}
