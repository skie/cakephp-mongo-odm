<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $listSampledQueries aggregation stage
 *
 * Lists sampled queries, optionally restricted to a single namespace
 * (e.g. `social.post`).
 */
class ListSampledQueries extends Stage
{
    /**
     * The stage options.
     *
     * @var array<string, mixed>
     */
    protected array $options;

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<string, mixed> $options The stage options
     */
    public function __construct(AggregationBuilder $builder, array $options = [])
    {
        parent::__construct($builder);
        $this->options = $options;
    }

    /**
     * Restrict sampled queries to a single namespace.
     *
     * @param string $namespace The namespace (e.g. `social.post`)
     * @return $this
     */
    public function namespace(string $namespace): static
    {
        $this->options['namespace'] = $namespace;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $listSampledQueries stage expression
     */
    public function getExpression(): array
    {
        return ['$listSampledQueries' => $this->options === [] ? (object)[] : $this->options];
    }
}
