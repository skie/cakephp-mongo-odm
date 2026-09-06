<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\Collection\CollectionInterface;
use Cake\ORM\Table;
use Crustum\Explorator\Builder;

/**
 * Explorator probe users table — Atlas Search integration fixture.
 *
 * SQL-backed hook carrier (mirrors `laravel-mongodb`
 * `Scout\Models\ScoutUser`): rows live in `explorator_users` on the `test`
 * connection while the search index lives in the shared `explorator_probes`
 * Mongo collection. Never touches SQL except through the standard ORM.
 */
class ExploratorUsersTable extends Table
{
    /**
     * @return string
     */
    #[\Override]
    public static function defaultConnectionName(): string
    {
        return 'test';
    }

    /**
     * @param array<string, mixed> $config Table config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('explorator_users');
        $this->setPrimaryKey('id');
        $this->setEntityClass(\TestApp\Model\Entity\ExploratorUser::class);
    }

    /**
     * Index collection name used when searching.
     *
     * @return string
     */
    public function searchableAs(): string
    {
        return 'explorator_probes';
    }

    /**
     * Index collection name used when writing documents.
     *
     * @return string
     */
    public function indexableAs(): string
    {
        return 'explorator_probes';
    }

    /**
     * Explorator key column.
     *
     * @return string
     */
    public function getExploratorKeyName(): string
    {
        return 'id';
    }

    /**
     * Hydrate entities for the given index keys, in any order.
     *
     * The engine restores search order itself.
     *
     * @param \Crustum\Explorator\Builder $builder Search builder
     * @param list<mixed> $ids Explorator keys
     * @return \Cake\Collection\CollectionInterface
     */
    public function getExploratorModelsByIds(Builder $builder, array $ids): CollectionInterface
    {
        return $this->find()->whereInList('id', $ids)->all();
    }
}
