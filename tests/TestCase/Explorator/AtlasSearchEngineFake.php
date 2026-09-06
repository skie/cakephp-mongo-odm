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
     * @inheritDoc
     */
    #[Override]
    protected function listSearchIndexes(MongoCollection $collection): iterable
    {
        return $this->fakeIndexes;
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
