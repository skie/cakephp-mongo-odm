<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $changeStreamSplitLargeEvent aggregation stage
 *
 * Splits change stream events larger than 16 MB into smaller fragments
 * (MongoDB 7.0+). Non-duplicable; use only when strictly necessary.
 */
class ChangeStreamSplitLargeEvent extends Stage
{
    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     */
    public function __construct(AggregationBuilder $builder)
    {
        parent::__construct($builder);
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $changeStreamSplitLargeEvent stage expression
     */
    public function getExpression(): array
    {
        return ['$changeStreamSplitLargeEvent' => (object)[]];
    }
}
