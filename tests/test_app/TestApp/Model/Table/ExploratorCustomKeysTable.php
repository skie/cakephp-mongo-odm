<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\ORM\Table;

/**
 * Explorator custom-key table — unit-test fixture.
 *
 * Mirrors `laravel-mongodb` `Scout\Models\SearchableModel`: distinct search
 * vs index collection names plus a custom explorator key name, proving the
 * engine routes reads/writes/keys through the hook methods.
 */
class ExploratorCustomKeysTable extends Table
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

        $this->setTable('explorator_custom_keys');
        $this->setPrimaryKey('id');
        $this->setEntityClass(\TestApp\Model\Entity\ExploratorCustomKey::class);
    }

    /**
     * Index collection name used when searching.
     *
     * @return string
     */
    public function searchableAs(): string
    {
        return 'explorator_custom_searchable';
    }

    /**
     * Index collection name used when writing documents.
     *
     * @return string
     */
    public function indexableAs(): string
    {
        return 'explorator_custom_indexable';
    }

    /**
     * Explorator key column.
     *
     * @return string
     */
    public function getExploratorKeyName(): string
    {
        return 'explorator_key';
    }
}
