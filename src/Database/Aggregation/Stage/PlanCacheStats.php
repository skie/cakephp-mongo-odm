<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $planCacheStats aggregation stage
 *
 * Returns plan cache information for a collection.
 */
class PlanCacheStats extends Stage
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
     * @return array<string, mixed> The $planCacheStats stage expression
     */
    public function getExpression(): array
    {
        return ['$planCacheStats' => (object)[]];
    }
}
