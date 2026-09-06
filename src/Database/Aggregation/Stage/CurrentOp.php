<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $currentOp aggregation stage
 *
 * Returns a stream of documents containing information on active and/or
 * dormant operations for the database instance.
 */
class CurrentOp extends Stage
{
    /**
     * The currentOp options.
     *
     * @var array<string, mixed>
     */
    protected array $options;

    /**
     * Constructor
     *
     * @param \Crustum\Mongo\Database\Aggregation\AggregationBuilder $builder The aggregation builder
     * @param array<string, mixed> $options The currentOp options
     */
    public function __construct(AggregationBuilder $builder, array $options = [])
    {
        parent::__construct($builder);
        $this->options = $options;
    }

    /**
     * Set whether to report operations belonging to all users.
     *
     * @param bool $allUsers Whether to include all users' operations
     * @return $this
     */
    public function allUsers(bool $allUsers = true): static
    {
        $this->options['allUsers'] = $allUsers;

        return $this;
    }

    /**
     * Set whether to include idle connections.
     *
     * @param bool $idleConnections Whether to include idle connections
     * @return $this
     */
    public function idleConnections(bool $idleConnections = true): static
    {
        $this->options['idleConnections'] = $idleConnections;

        return $this;
    }

    /**
     * Set whether to report on idle cursors.
     *
     * @param bool $idleCursors Whether to include idle cursors
     * @return $this
     */
    public function idleCursors(bool $idleCursors = true): static
    {
        $this->options['idleCursors'] = $idleCursors;

        return $this;
    }

    /**
     * Set whether to report on idle sessions.
     *
     * @param bool $idleSessions Whether to include idle sessions
     * @return $this
     */
    public function idleSessions(bool $idleSessions = true): static
    {
        $this->options['idleSessions'] = $idleSessions;

        return $this;
    }

    /**
     * Set whether to report only operations running locally on the mongos.
     *
     * @param bool $localOps Whether to report local operations only
     * @return $this
     */
    public function localOps(bool $localOps = true): static
    {
        $this->options['localOps'] = $localOps;

        return $this;
    }

    /**
     * Set whether callstack information is returned with waiting-for-latch output.
     *
     * @param bool $backtrace Whether to include callstack information
     * @return $this
     */
    public function backtrace(bool $backtrace = true): static
    {
        $this->options['backtrace'] = $backtrace;

        return $this;
    }

    /**
     * Set an arbitrary currentOp option.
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
     * @return array<string, mixed> The $currentOp stage expression
     */
    public function getExpression(): array
    {
        return ['$currentOp' => $this->options === [] ? (object)[] : $this->options];
    }
}
