<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\ORM\Table;

/**
 * Explorator same-namespace table — guard fixture.
 *
 * Mirrors `laravel-mongodb` `Scout\Models\SearchableInSameNamespace`:
 * indexing into the model's own collection is prohibited, so the engine
 * must throw before any I/O happens.
 */
class ExploratorSameNamespacesTable extends Table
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

        $this->setTable('explorator_same_namespaces');
        $this->setPrimaryKey('id');
    }

    /**
     * Index collection name deliberately equal to the model collection.
     *
     * @return string
     */
    public function indexableAs(): string
    {
        return $this->getTable();
    }
}
