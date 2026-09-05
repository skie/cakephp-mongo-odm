<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $searchMeta aggregation stage
 *
 * Returns different types of metadata result documents for an Atlas Search
 * query (facets, count). Sibling of the `$search` stage.
 */
class SearchMeta extends Stage
{
    /**
     * The searchMeta specification (Atlas Search operators, e.g. facet/count).
     *
     * @var array<string, mixed>
     */
    protected array $spec;

    /**
     * The index name.
     *
     * @var string|null
     */
    protected ?string $index = null;

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<string, mixed> $spec The searchMeta specification
     */
    public function __construct(AggregationBuilder $builder, array $spec)
    {
        parent::__construct($builder);
        $this->spec = $spec;
    }

    /**
     * Set the index name.
     *
     * @param string $index The index name
     * @return $this
     */
    public function index(string $index): static
    {
        $this->index = $index;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $searchMeta stage expression
     */
    public function getExpression(): array
    {
        $body = $this->spec;

        if ($this->index !== null) {
            $body = ['index' => $this->index] + $body;
        }

        return ['$searchMeta' => $body];
    }
}
