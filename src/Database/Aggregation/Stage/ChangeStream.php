<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $changeStream aggregation stage
 *
 * Streams change events for real-time sync features. Must be the pipeline
 * head and is non-duplicable.
 */
class ChangeStream extends Stage
{
    /**
     * `fullDocument` option: change notifications do not include the full document.
     *
     * @var string
     */
    public const FULL_DOCUMENT_DEFAULT = 'default';

    /**
     * `fullDocument` option: include the post-change document, error if missing.
     *
     * @var string
     */
    public const FULL_DOCUMENT_REQUIRED = 'required';

    /**
     * `fullDocument` option: include the current majority-committed document.
     *
     * @var string
     */
    public const FULL_DOCUMENT_UPDATE_LOOKUP = 'updateLookup';

    /**
     * `fullDocument` option: include the post-change document when available.
     *
     * @var string
     */
    public const FULL_DOCUMENT_WHEN_AVAILABLE = 'whenAvailable';

    /**
     * `fullDocumentBeforeChange` option: disable pre-change document inclusion.
     *
     * @var string
     */
    public const FULL_DOCUMENT_BEFORE_CHANGE_OFF = 'off';

    /**
     * `fullDocumentBeforeChange` option: include pre-change document when available.
     *
     * @var string
     */
    public const FULL_DOCUMENT_BEFORE_CHANGE_WHEN_AVAILABLE = 'whenAvailable';

    /**
     * `fullDocumentBeforeChange` option: include pre-change document, fail if unavailable.
     *
     * @var string
     */
    public const FULL_DOCUMENT_BEFORE_CHANGE_REQUIRED = 'required';

    /**
     * The change stream options.
     *
     * @var array<string, mixed>
     */
    protected array $options;

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<string, mixed> $options The change stream options
     */
    public function __construct(AggregationBuilder $builder, array $options = [])
    {
        parent::__construct($builder);
        $this->options = $options;
    }

    /**
     * Set whether the change stream includes all changes in the cluster.
     *
     * @param bool $allChangesForCluster Whether to include all cluster changes
     * @return $this
     */
    public function allChangesForCluster(bool $allChangesForCluster = true): static
    {
        $this->options['allChangesForCluster'] = $allChangesForCluster;

        return $this;
    }

    /**
     * Set the `fullDocument` option.
     *
     * @param string $fullDocument One of the FULL_DOCUMENT_* constants
     * @return $this
     */
    public function fullDocument(string $fullDocument): static
    {
        $this->options['fullDocument'] = $fullDocument;

        return $this;
    }

    /**
     * Set the `fullDocumentBeforeChange` option.
     *
     * @param string $fullDocumentBeforeChange One of the FULL_DOCUMENT_BEFORE_CHANGE_* constants
     * @return $this
     */
    public function fullDocumentBeforeChange(string $fullDocumentBeforeChange): static
    {
        $this->options['fullDocumentBeforeChange'] = $fullDocumentBeforeChange;

        return $this;
    }

    /**
     * Set whether to include additional change events (DDL, index operations).
     *
     * @param bool $showExpandedEvents Whether to show expanded events
     * @return $this
     */
    public function showExpandedEvents(bool $showExpandedEvents = true): static
    {
        $this->options['showExpandedEvents'] = $showExpandedEvents;

        return $this;
    }

    /**
     * Set an arbitrary change stream option.
     *
     * @param string $name The option name
     * @param mixed $value The option value
     * @return $this
     */
    public function option(string $name, mixed $value): static
    {
        $this->options[$name] = $value;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $changeStream stage expression
     */
    public function getExpression(): array
    {
        return ['$changeStream' => $this->options === [] ? (object)[] : $this->options];
    }
}
