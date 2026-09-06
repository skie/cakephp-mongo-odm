<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\ORM\Entity;

/**
 * Explorator probe user entity — Atlas Search integration fixture.
 *
 * SQL-backed counterpart of the indexed Mongo document (mirrors
 * `laravel-mongodb` `Scout\Models\ScoutUser`, which is SQLite-backed while
 * the index lives in MongoDB). Hydration (`getExploratorModelsByIds`) reads
 * these rows; the search index holds `toSearchableArray()` payloads keyed by
 * `getExploratorKey()`.
 *
 * @property int $id
 * @property string|null $title
 * @property string|null $color
 */
class ExploratorUser extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '*' => true,
    ];

    /**
     * @var array<string, mixed>
     */
    protected array $exploratorMetadata = [];

    /**
     * Searchable payload pushed to the Atlas index collection.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'title' => $this->get('title'),
            'color' => $this->get('color'),
        ];
    }

    /**
     * Index document key.
     *
     * @return mixed
     */
    public function getExploratorKey(): mixed
    {
        return $this->get('id');
    }

    /**
     * Metadata merged into the indexed payload on update.
     *
     * @return array<string, mixed>
     */
    public function exploratorMetadata(): array
    {
        return $this->exploratorMetadata;
    }

    /**
     * Attach search-result metadata during hydration.
     *
     * @param string $key Metadata key
     * @param mixed $value Metadata value
     * @return $this
     */
    public function withExploratorMetadata(string $key, mixed $value)
    {
        $this->exploratorMetadata[$key] = $value;

        return $this;
    }
}
