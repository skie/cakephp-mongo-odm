<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database\Aggregation\Stage;

use Crustum\Mongo\Database\Aggregation\AggregationBuilder;

/**
 * $listLocalSessions aggregation stage
 *
 * Lists sessions cached in memory by the mongod/mongos instance.
 */
class ListLocalSessions extends Stage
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
     * List sessions for all users.
     *
     * @param bool $allUsers Whether to list all users' sessions
     * @return $this
     */
    public function allUsers(bool $allUsers = true): static
    {
        $this->options['allUsers'] = $allUsers;

        return $this;
    }

    /**
     * List sessions for the specified users.
     *
     * @param list<array{user: string, db: string}> $users The users to list sessions for
     * @return $this
     */
    public function users(array $users): static
    {
        $this->options['users'] = $users;

        return $this;
    }

    /**
     * Get the MongoDB aggregation stage expression
     *
     * @return array<string, mixed> The $listLocalSessions stage expression
     */
    public function getExpression(): array
    {
        return ['$listLocalSessions' => $this->options === [] ? (object)[] : $this->options];
    }
}
