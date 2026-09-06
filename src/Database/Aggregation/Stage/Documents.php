<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $documents aggregation stage
 *
 * Returns literal documents from input values. Useful for lookups against
 * static data, `$lookup` with `from: { $documents: [...] }`, and pipeline
 * testing.
 */
class Documents extends Stage
{
    /**
     * The literal documents.
     *
     * @var list<array<string, mixed>>
     */
    protected array $documents;

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<array-key, array<string, mixed>> $documents The literal documents
     */
    public function __construct(AggregationBuilder $builder, array $documents = [])
    {
        parent::__construct($builder);
        $this->documents = array_values($documents);
    }

    /**
     * Append a literal document.
     *
     * @param array<string, mixed> $document The document to append
     * @return $this
     */
    public function addDocument(array $document): static
    {
        $this->documents[] = $document;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $documents stage expression
     */
    public function getExpression(): array
    {
        return ['$documents' => $this->documents];
    }
}
