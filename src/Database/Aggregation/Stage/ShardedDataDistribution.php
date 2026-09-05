<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $shardedDataDistribution aggregation stage
 *
 * Returns information about the distribution of sharded collection data.
 */
class ShardedDataDistribution extends Stage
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
     * @return array<string, mixed> The $shardedDataDistribution stage expression
     */
    public function getExpression(): array
    {
        return ['$shardedDataDistribution' => (object)[]];
    }
}
