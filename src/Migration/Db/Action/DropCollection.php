<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

/**
 * Drops an existing collection.
 */
class DropCollection extends Action
{
    /**
     * Constructor.
     *
     * @param string $name Collection name
     * @param array<string, mixed>|null $snapshot Pre-image captured at intent-build time for inversion
     *   (`validator` + `indexes` keys), or null when unknown
     */
    public function __construct(
        protected string $name,
        protected ?array $snapshot = null,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'dropCollection';
    }

    /**
     * Returns the collection name.
     *
     * @return string
     */
    public function getCollectionName(): string
    {
        return $this->name;
    }

    /**
     * Returns the captured pre-image for inversion, if any.
     *
     * @return array<string, mixed>|null
     */
    public function getSnapshot(): ?array
    {
        return $this->snapshot;
    }

    /**
     * Whether a pre-image was captured for inversion.
     *
     * @return bool
     */
    public function hasSnapshot(): bool
    {
        return $this->snapshot !== null;
    }
}
