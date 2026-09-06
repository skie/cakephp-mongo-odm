<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $search aggregation stage
 *
 * Performs full-text search using Atlas Search. The spec accepts either a
 * raw operator array or {@see \Crustum\Mongo\Database\Aggregation\SearchSpec}
 * factory output (which is itself a plain spec array).
 *
 * @rewritten-from \Doctrine\ODM\MongoDB\Aggregation\Stage\Search
 */
class Search extends Stage
{
    /**
     * The search specification
     *
     * @var array<string, mixed>
     */
    protected array $search;

    /**
     * The index name
     *
     * @var string|null
     */
    protected ?string $index = null;

    /**
     * Extra stage-level fields merged over the operator spec.
     *
     * @var array<string, mixed>
     */
    protected array $options = [];

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<string, mixed>                              $search  The search specification
     */
    public function __construct(AggregationBuilder $builder, array $search)
    {
        parent::__construct($builder);
        $this->search = $search;
    }

    /**
     * Set the index name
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
     * Merge an Atlas Search operator spec into the stage.
     *
     * Accepts {@see \Crustum\Mongo\Database\Aggregation\SearchSpec} factory
     * output or an equivalent raw operator array.
     *
     * @param array<string, mixed> $operator The operator spec (e.g. `SearchSpec::text()` output)
     * @return $this
     */
    public function operator(array $operator): static
    {
        $this->search = $operator + $this->search;

        return $this;
    }

    /**
     * Set a stage-level field merged over the operator spec.
     *
     * Accepts any documented `$search` field such as `concurrent`, `count`,
     * `highlight`, `returnStoredSource`, `scoreDetails`, `searchAfter`,
     * `searchBefore`, `sort` or `tracking`.
     *
     * @param string $name The field name
     * @param mixed $value The field value
     * @return $this
     */
    public function option(string $name, mixed $value): static
    {
        $this->options[$name] = $value;

        return $this;
    }

    /**
     * Set several stage-level fields merged over the operator spec.
     *
     * @param array<string, mixed> $options The fields keyed by name
     * @return $this
     */
    public function options(array $options): static
    {
        $this->options = $options + $this->options;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $search stage expression
     */
    public function getExpression(): array
    {
        $searchStage = array_merge($this->search, $this->options);

        if ($this->index !== null) {
            $searchStage = ['index' => $this->index] + $searchStage;
        }

        return ['$search' => $searchStage];
    }
}
