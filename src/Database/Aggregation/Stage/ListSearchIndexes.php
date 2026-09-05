<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $listSearchIndexes aggregation stage
 *
 * Returns information about Atlas Search indexes on the collection. When
 * neither id nor name is given, all indexes are returned.
 */
class ListSearchIndexes extends Stage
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
     * Restrict the listing to the index with the given id.
     *
     * @param string $id The index id
     * @return $this
     */
    public function id(string $id): static
    {
        $this->options['id'] = $id;

        return $this;
    }

    /**
     * Restrict the listing to the index with the given name.
     *
     * @param string $name The index name
     * @return $this
     */
    public function name(string $name): static
    {
        $this->options['name'] = $name;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $listSearchIndexes stage expression
     */
    public function getExpression(): array
    {
        return ['$listSearchIndexes' => $this->options === [] ? (object)[] : $this->options];
    }
}
