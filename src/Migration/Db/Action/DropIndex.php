<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Action;

/**
 * Drops an index from a collection.
 *
 * @inspired-by \Migrations\Db\Action\DropIndex
 */
class DropIndex extends Action
{
    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param string $indexName Index name
     * @param array<string, int|string>|null $key Index key map (captured for inversion)
     * @param array<string, mixed> $options Index options (captured for inversion)
     */
    public function __construct(
        protected string $collection,
        protected string $indexName,
        protected ?array $key = null,
        protected array $options = [],
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'dropIndex';
    }

    /**
     * Returns the collection name.
     *
     * @return string
     */
    public function getCollectionName(): string
    {
        return $this->collection;
    }

    /**
     * Returns the index name.
     *
     * @return string
     */
    public function getIndexName(): string
    {
        return $this->indexName;
    }

    /**
     * Returns the captured index key map, if any.
     *
     * Forward execution only needs the name; the key exists so
     * `Plan::executeInverse()` and `RecordingAdapter` can re-create
     * the exact index instead of fabricating one.
     *
     * @return array<string, int|string>|null
     */
    public function getKey(): ?array
    {
        return $this->key;
    }

    /**
     * Returns the captured index options, if any.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }
}
