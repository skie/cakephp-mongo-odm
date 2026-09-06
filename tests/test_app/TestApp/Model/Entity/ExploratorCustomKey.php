<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\ORM\Entity;

/**
 * Explorator custom-key entity — unit-test fixture.
 *
 * Mirrors `laravel-mongodb` `Scout\Models\SearchableModel`: the index key
 * differs from the primary key (`explorator_key`, defaulting to
 * `'key_' . id`), proving the engine honors custom key names.
 *
 * @property int $id
 * @property string|null $explorator_key
 * @property string|null $title
 */
class ExploratorCustomKey extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
    ];

    /**
     * Searchable payload pushed to the Atlas index collection.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'title' => $this->get('title'),
        ];
    }

    /**
     * Index document key, falling back to a derived key.
     *
     * @return mixed
     */
    public function getExploratorKey(): mixed
    {
        return $this->get('explorator_key') ?: 'key_' . $this->get('id');
    }
}
