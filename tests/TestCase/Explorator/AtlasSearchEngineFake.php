<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Explorator;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Explorator\AtlasSearchEngine;
use MongoDB\Collection as MongoCollection;
use MongoDB\Database as MongoDatabase;
use Override;

/**
 * Atlas engine with faked driver-boundary seams.
 *
 * @see \Crustum\Mongo\Explorator\AtlasSearchEngine::runAggregate()
 */
class AtlasSearchEngineFake extends AtlasSearchEngine
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $capturedPipeline = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $fakeDocs = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $fakeIndexes = [];

    /**
     * @var bool
     */
    public bool $fakeExists = false;

    /**
     * Swap the connection (createIndex tests need their own database double).
     *
     * @param \Crustum\Mongo\Database\Connection $connection Connection
     * @return $this
     */
    public function withConnection(Connection $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    protected function runAggregate(MongoCollection $collection, array $pipeline): array
    {
        $this->capturedPipeline = $pipeline;

        return $this->fakeDocs;
    }

    /**
     * Queued index states consumed one listSearchIndexes() call at a time.
     *
     * Each entry is the full iterable for one call, letting createIndex()
     * wait through a BUILDING state into READY with a single sleep.
     *
     * @var list<iterable<array-key, mixed>>
     */
    public array $queuedIndexStates = [];

    /**
     * @inheritDoc
     */
    #[Override]
    protected function listSearchIndexes(MongoCollection $collection): iterable
    {
        if ($this->queuedIndexStates !== []) {
            return array_shift($this->queuedIndexStates);
        }

        return $this->fakeIndexes;
    }

    /**
     * Run a real aggregation (live-server probe for the driver seam).
     *
     * @param \MongoDB\Database $database Mongo database
     * @param string $collection Collection name
     * @param list<array<string, mixed>> $pipeline Aggregation pipeline
     * @return list<array<string, mixed>>
     */
    public function probeRunAggregate(MongoDatabase $database, string $collection, array $pipeline): array
    {
        return parent::runAggregate($database->selectCollection($collection), $pipeline);
    }

    /**
     * Check a real collection (live-server probe for the driver seam).
     *
     * @param \MongoDB\Database $database Mongo database
     * @param string $name Collection name
     * @return bool
     */
    public function probeCollectionExists(MongoDatabase $database, string $name): bool
    {
        return parent::collectionExists($database, $name);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    protected function collectionExists(MongoDatabase $database, string $name): bool
    {
        return $this->fakeExists;
    }
}
