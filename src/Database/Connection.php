<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use Cake\Cache\Cache;
use Cake\Core\Exception\CakeException;
use Cake\Database\ExpressionInterface;
use Cake\Datasource\ConnectionInterface;
use Closure;
use Crustum\Mongo\Database\Driver\DriverInterface;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Query\DeleteQuery;
use Crustum\Mongo\Database\Query\InsertQuery;
use Crustum\Mongo\Database\Query\Query;
use Crustum\Mongo\Database\Query\QueryFactory;
use Crustum\Mongo\Database\Query\SelectQuery;
use Crustum\Mongo\Database\Query\UpdateQuery;
use Crustum\Mongo\Database\Schema\CachedSchemaCollection;
use Crustum\Mongo\Database\Schema\SchemaCollection;
use Crustum\Mongo\Datasource\SchemaCollectionInterface;
use MongoDB\Client;
use MongoDB\Collection;
use MongoDB\Database;
use MongoDB\Driver\Session;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * Mongo connection implementing `Cake\Datasource\ConnectionInterface`.
 *
 * Owns the driver and dispatches compiled queries to the underlying MongoDB
 * collection operations.
 *
 * @inspired-by \Cake\Database\Connection
 */
class Connection implements ConnectionInterface
{
    public const string ROLE_READ = 'read';

    public const string ROLE_WRITE = 'write';

    /**
     * The read driver (replica-set secondary / readPreference).
     *
     * @var \Crustum\Mongo\Database\Driver\DriverInterface
     */
    protected DriverInterface $readDriver;

    /**
     * The write driver (primary).
     *
     * @var \Crustum\Mongo\Database\Driver\DriverInterface
     */
    protected DriverInterface $writeDriver;

    /**
     * Connection name.
     *
     * @var string
     */
    protected string $name;

    /**
     * Connection config.
     *
     * @var array<string, mixed>
     */
    protected array $config;

    /**
     * Result cache cacher.
     *
     * @var \Psr\SimpleCache\CacheInterface|null
     */
    protected ?CacheInterface $cacher = null;

    /**
     * The schema collection.
     *
     * @var \Crustum\Mongo\Datasource\SchemaCollectionInterface|null
     */
    protected ?SchemaCollectionInterface $schemaCollection = null;

    /**
     * The query factory.
     *
     * @var \Crustum\Mongo\Database\Query\QueryFactory|null
     */
    protected ?QueryFactory $queryFactory = null;

    /**
     * The active transaction session.
     *
     * @var \MongoDB\Driver\Session|null
     */
    protected ?Session $session = null;

    /**
     * Whether a transaction has been started.
     *
     * @var bool
     */
    protected bool $transactionStarted = false;

    /**
     * Nested transaction depth (Mongo has no savepoints; nesting is emulated).
     *
     * @var int
     */
    protected int $transactionLevel = 0;

    /**
     * Callbacks to run after the outermost commit.
     *
     * @var list<\Closure>
     */
    protected array $afterCommitCallbacks = [];

    /**
     * Whether query logging is enabled.
     *
     * @var bool|null
     */
    protected ?bool $transactionsSupported = null;

    /**
     * Constructor.
     *
     * Signature matches `Cake\Database\Connection` (constructed by
     * `Cake\Datasource\ConnectionManager` with the connection config, where the
     * `name` key carries the connection name).
     *
     * @param array<string, mixed> $config Connection config.
     */
    public function __construct(array $config = [])
    {
        $this->name = (string)($config['name'] ?? '');
        $this->config = $config;

        [$this->readDriver, $this->writeDriver] = $this->createDrivers($config);
    }

    /**
     * Builds the read and write drivers from the connection config.
     *
     * Mirrors cake60 `Connection::createDrivers()`: a config with `read` /
     * `write` sub-arrays builds two drivers (each tagged with its `_role`);
     * a flat config reuses one driver for both roles.
     *
     * @param array<string, mixed> $config Connection config.
     * @return array{\Crustum\Mongo\Database\Driver\DriverInterface, \Crustum\Mongo\Database\Driver\DriverInterface} [read, write]
     */
    protected function createDrivers(array $config): array
    {
        $driverClass = $config['driver'] ?? MongoDriver::class;
        if ($driverClass instanceof DriverInterface) {
            return [$driverClass, $driverClass];
        }

        if (!is_string($driverClass) || !is_subclass_of($driverClass, DriverInterface::class)) {
            throw new CakeException(sprintf(
                'Driver class `%s` must implement %s.',
                is_object($driverClass) ? $driverClass::class : (string)$driverClass,
                DriverInterface::class,
            ));
        }

        $sharedConfig = array_diff_key($config, array_flip([
            'name',
            'driver',
            'cacheMetadata',
            'cacheKeyPrefix',
            'read',
            'write',
        ]));
        $sharedConfig['name'] = (string)($config['name'] ?? '');

        $writeConfig = ($config['write'] ?? []) + $sharedConfig;
        $readConfig = ($config['read'] ?? []) + $sharedConfig;
        if (array_key_exists('write', $config) || array_key_exists('read', $config)) {
            $readDriver = new $driverClass(['_role' => self::ROLE_READ] + $readConfig);
            $writeDriver = new $driverClass(['_role' => self::ROLE_WRITE] + $writeConfig);
        } else {
            $readDriver = new $driverClass(['_role' => self::ROLE_WRITE] + $writeConfig);
            $writeDriver = $readDriver;
        }

        return [$readDriver, $writeDriver];
    }

    /**
     * @inheritDoc
     */
    public function getDriver(string $role = self::ROLE_WRITE): DriverInterface
    {
        return $role === self::ROLE_READ ? $this->getReadDriver() : $this->getWriteDriver();
    }

    /**
     * Returns the read driver.
     *
     * @return \Crustum\Mongo\Database\Driver\DriverInterface
     */
    public function getReadDriver(): DriverInterface
    {
        return $this->readDriver;
    }

    /**
     * Returns the write driver.
     *
     * @return \Crustum\Mongo\Database\Driver\DriverInterface
     */
    public function getWriteDriver(): DriverInterface
    {
        return $this->writeDriver;
    }

    /**
     * Returns the write driver's query logger.
     *
     * DebugKit's SqlLogPanel only calls `Connection::getLogger()` when the
     * driver is not a Cake SQL `Driver`. Without this, it builds
     * `DebugLog(null)` and `setLogger()` wipes Speculum / app loggers.
     *
     * @return \Psr\Log\LoggerInterface|null
     */
    public function getLogger(): ?LoggerInterface
    {
        $driver = $this->getWriteDriver();
        if (!method_exists($driver, 'getLogger')) {
            return null;
        }

        $logger = $driver->getLogger();

        return $logger instanceof LoggerInterface ? $logger : null;
    }

    /**
     * Sets the write driver's query logger (DebugKit / Speculum compatibility).
     *
     * @param \Psr\Log\LoggerInterface $logger Logger instance.
     * @return void
     */
    public function setLogger(LoggerInterface $logger): void
    {
        $driver = $this->getWriteDriver();
        if (method_exists($driver, 'setLogger')) {
            $driver->setLogger($logger);
        }
    }

    /**
     * @inheritDoc
     */
    public function setCacher(CacheInterface $cacher): static
    {
        $this->cacher = $cacher;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getCacher(): CacheInterface
    {
        if ($this->cacher instanceof CacheInterface) {
            return $this->cacher;
        }

        $configName = $this->config['cacheMetadata'] ?? '_cake_model_';
        if (!is_string($configName)) {
            $configName = '_cake_model_';
        }

        return $this->cacher = Cache::pool($configName);
    }

    /**
     * @inheritDoc
     */
    public function configName(): string
    {
        return $this->name;
    }

    /**
     * @inheritDoc
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * Returns the Mongo client.
     *
     * @return \MongoDB\Client
     */
    public function getClient(): Client
    {
        return $this->getDriver()->getClient();
    }

    /**
     * Returns the configured database.
     *
     * @return \MongoDB\Database
     */
    public function getDatabase(): Database
    {
        return $this->getDriver()->getDatabase();
    }

    /**
     * Returns a collection by name.
     *
     * @param string $name Collection name.
     * @return \MongoDB\Collection
     */
    public function getCollection(string $name): Collection
    {
        return $this->getDriver()->getCollection($name);
    }

    /**
     * Returns the schema collection (introspection) for this connection.
     *
     * When schema caching is enabled via `cacheMetadata()`, a
     * `CachedSchemaCollection` decorator is returned. The wrapper is built per
     * call so toggling `cacheMetadata()` (e.g. across tests on a shared
     * connection) takes effect immediately.
     *
     * @return \Crustum\Mongo\Datasource\SchemaCollectionInterface
     */
    public function getSchemaCollection(): SchemaCollectionInterface
    {
        $this->schemaCollection ??= new SchemaCollection($this);
        assert($this->schemaCollection instanceof SchemaCollection);

        $cacheName = $this->config['cacheMetadata'] ?? null;
        if ($cacheName !== null) {
            return new CachedSchemaCollection($this->schemaCollection, $this->name, Cache::pool((string)$cacheName));
        }

        return $this->schemaCollection;
    }

    /**
     * Enables or disables metadata caching for schema introspection.
     *
     * @param string|false $cacheConfigName The cache config name to use, or `false` to disable.
     * @return $this
     */
    public function cacheMetadata(string|false $cacheConfigName): static
    {
        if ($cacheConfigName === false) {
            unset($this->config['cacheMetadata']);
        } else {
            $this->config['cacheMetadata'] = $cacheConfigName;
        }

        return $this;
    }

    /**
     * Replaces the schema collection instance.
     *
     * @param \Crustum\Mongo\Datasource\SchemaCollectionInterface $schemaCollection The schema collection.
     * @return $this
     */
    public function setSchemaCollection(SchemaCollectionInterface $schemaCollection): static
    {
        $this->schemaCollection = $schemaCollection;

        return $this;
    }

    /**
     * Returns the query factory for this connection.
     *
     * @return \Crustum\Mongo\Database\Query\QueryFactory
     */
    public function queryFactory(): QueryFactory
    {
        return $this->queryFactory ??= new QueryFactory($this);
    }

    /**
     * Creates a select query for this connection.
     *
     * @param \Cake\Database\ExpressionInterface|\Closure|array<int|string, mixed>|string|float|int $fields Fields for the select clause.
     * @param array<int, string>|string $collection The collection(s) to query.
     * @param array<int|string, string> $types Field => type map used to cast values.
     * @return \Crustum\Mongo\Database\Query\SelectQuery
     */
    public function selectQuery(
        ExpressionInterface|Closure|array|string|float|int $fields = [],
        array|string $collection = [],
        array $types = [],
    ): SelectQuery {
        return $this->queryFactory()->select($fields, $collection, $types);
    }

    /**
     * Creates an insert query for this connection.
     *
     * @param string|null $collection The collection to insert into.
     * @param array<string, mixed> $values The document to insert.
     * @param array<int|string, string> $types Field => type map used to cast values.
     * @return \Crustum\Mongo\Database\Query\InsertQuery
     */
    public function insertQuery(?string $collection = null, array $values = [], array $types = []): InsertQuery
    {
        return $this->queryFactory()->insert($collection, $values, $types);
    }

    /**
     * Creates an update query for this connection.
     *
     * @param string|null $collection The collection to update.
     * @param array<string, mixed> $values The update assignments.
     * @param array<string, mixed> $conditions The filter conditions.
     * @param array<int|string, string> $types Field => type map used to cast values.
     * @return \Crustum\Mongo\Database\Query\UpdateQuery
     */
    public function updateQuery(
        ?string $collection = null,
        array $values = [],
        array $conditions = [],
        array $types = [],
    ): UpdateQuery {
        return $this->queryFactory()->update($collection, $values, $conditions, $types);
    }

    /**
     * Creates a delete query for this connection.
     *
     * @param string|null $collection The collection to delete from.
     * @param array<string, mixed> $conditions The filter conditions.
     * @param array<int|string, string> $types Field => type map used to cast values.
     * @return \Crustum\Mongo\Database\Query\DeleteQuery
     */
    public function deleteQuery(?string $collection = null, array $conditions = [], array $types = []): DeleteQuery
    {
        return $this->queryFactory()->delete($collection, $conditions, $types);
    }

    /**
     * Executes a compiled query.
     *
     * @param \Crustum\Mongo\Database\Query\Query $query The query to run.
     * @return mixed The result of the underlying MongoDB operation.
     * @throws \Cake\Core\Exception\CakeException On unsupported query types.
     */
    public function run(Query $query): mixed
    {
        $compiled = $query->compile();
        $driver = $this->getDriver($query->getConnectionRole());
        $collection = $driver->getCollection((string)($compiled['collection'] ?? ''));

        $options = $compiled['options'] ?? [];
        if ($this->session instanceof Session) {
            $options['session'] = $this->session;
        }

        return match ((string)$compiled['type']) {
            'find' => $collection->find($compiled['filter'] ?? [], $options),
            'aggregate' => $collection->aggregate($compiled['pipeline'] ?? [], $options),
            Query::TYPE_INSERT => $this->doInsert($collection, $compiled['documents'] ?? [], $options),
            Query::TYPE_UPDATE => $this->doUpdate(
                $collection,
                $compiled['filter'] ?? [],
                $compiled['update'] ?? [],
                $options,
            ),
            Query::TYPE_DELETE => $collection
                ->deleteMany($compiled['filter'] ?? [], $options)
                ->getDeletedCount(),
            default => throw new CakeException(sprintf('Unsupported query type `%s`.', $compiled['type'])),
        };
    }

    /**
     * Runs an update and returns the number of written documents.
     *
     * An upserted insert counts as written, so callers can treat any
     * positive count as success without inspecting the write result.
     *
     * @param \MongoDB\Collection $collection The collection.
     * @param array<string, mixed> $filter The filter conditions.
     * @param list<array<string, mixed>>|array<string, mixed> $update The update operators or pipeline.
     * @param array<string, mixed> $options Update options.
     * @return int The number of modified plus upserted documents.
     */
    protected function doUpdate(
        Collection $collection,
        array $filter,
        array $update,
        array $options,
    ): int {
        $result = $collection->updateMany($filter, $update, $options);

        return $result->getModifiedCount() + $result->getUpsertedCount();
    }

    /**
     * Inserts one or many documents and returns the inserted identifiers.
     *
     * @param \MongoDB\Collection $collection The collection.
     * @param list<array<string, mixed>> $documents The documents.
     * @param array<string, mixed> $options Insert options.
     * @return list<string>
     */
    protected function doInsert(Collection $collection, array $documents, array $options): array
    {
        if (count($documents) === 1) {
            $result = $collection->insertOne($documents[0], $options);

            return [(string)$result->getInsertedId()];
        }

        $result = $collection->insertMany($documents, $options);

        return array_values(array_map(strval(...), $result->getInsertedIds()));
    }

    /**
     * Starts a new transaction.
     *
     * Nested `begin()` calls increment the transaction level; only the
     * outermost level maps to a real Mongo session transaction.
     *
     * On servers without replica-set/mongos support (e.g. a standalone) the
     * transaction is emulated: state is tracked so `commit()`/`rollback()` /
     * `afterCommit()` keep their semantics, but writes are not atomic.
     *
     * @return void
     */
    public function begin(): void
    {
        if ($this->transactionStarted) {
            $this->transactionLevel++;

            return;
        }

        $this->transactionStarted = true;
        $this->transactionLevel = 0;

        if (!$this->supportsTransactions()) {
            return;
        }

        $session = $this->getClient()->startSession();
        $session->startTransaction();

        $this->session = $session;
    }

    /**
     * Commits the current transaction and runs registered after-commit callbacks.
     *
     * Nested commits decrement the level without committing.
     *
     * @return bool true on success, false otherwise.
     */
    public function commit(): bool
    {
        if (!$this->transactionStarted) {
            return false;
        }

        if ($this->transactionLevel > 0) {
            $this->transactionLevel--;

            return true;
        }

        $session = $this->session;
        $this->transactionStarted = false;
        $this->session = null;

        if ($session instanceof Session) {
            $session->commitTransaction();
        }

        $callbacks = $this->afterCommitCallbacks;
        $this->afterCommitCallbacks = [];
        foreach ($callbacks as $callback) {
            $callback();
        }

        return true;
    }

    /**
     * Rolls back the current transaction and discards after-commit callbacks.
     *
     * @return bool true on success, false otherwise.
     */
    public function rollback(): bool
    {
        if (!$this->transactionStarted) {
            return false;
        }

        if ($this->transactionLevel > 0) {
            $this->transactionLevel--;

            return true;
        }

        $session = $this->session;
        $this->transactionStarted = false;
        $this->session = null;

        if ($session instanceof Session) {
            $session->abortTransaction();
        }

        $this->afterCommitCallbacks = [];

        return true;
    }

    /**
     * Returns whether the server supports multi-document transactions.
     *
     * The result is probed once per connection instance and cached.
     *
     * @return bool
     */
    public function supportsTransactions(): bool
    {
        if ($this->transactionsSupported !== null) {
            return $this->transactionsSupported;
        }

        try {
            $database = $this->getDatabase();
            $session = $this->getClient()->startSession();
            $session->startTransaction();
            $database->command(['ping' => 1], ['session' => $session]);
            $session->abortTransaction();

            return $this->transactionsSupported = true;
        } catch (Throwable) {
            return $this->transactionsSupported = false;
        }
    }

    /**
     * Registers a callback to run after the outermost transaction commits.
     *
     * When no transaction is active the callback runs immediately.
     *
     * @param \Closure $callback Callback to execute after commit.
     * @return void
     */
    public function afterCommit(Closure $callback): void
    {
        if (!$this->transactionStarted) {
            $callback();

            return;
        }

        $this->afterCommitCallbacks[] = $callback;
    }

    /**
     * Returns whether a transaction is currently active.
     *
     * @return bool
     */
    public function inTransaction(): bool
    {
        return $this->transactionStarted;
    }

    /**
     * Executes a callable within a transaction.
     *
     * @param \Closure $callback Callable that will be executed in a transaction.
     * @return mixed The return value of the callback.
     * @throws \Throwable Rethrows the exception after rolling back.
     */
    public function transactional(Closure $callback): mixed
    {
        $this->begin();

        try {
            $result = $callback($this);
            if ($result === false) {
                $this->rollback();

                return false;
            }

            $this->commit();

            return $result;
        } catch (Throwable $throwable) {
            $this->rollback();

            throw $throwable;
        }
    }

    /**
     * Returns the active transaction session, if any.
     *
     * @return \MongoDB\Driver\Session|null
     */
    public function getSession(): ?Session
    {
        return $this->session;
    }

    /**
     * Returns an array that can be used to describe the internal state of this
     * object.
     *
     * Secrets (password, username, host, database, port) are masked.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $secrets = [
            'password' => '*****',
            'username' => '*****',
            'host' => '*****',
            'database' => '*****',
            'port' => '*****',
        ];
        $replace = array_intersect_key($secrets, $this->config);
        $config = $replace + $this->config;

        if (isset($config['read'])) {
            $config['read'] = array_intersect_key($secrets, $config['read']) + $config['read'];
        }

        if (isset($config['write'])) {
            $config['write'] = array_intersect_key($secrets, $config['write']) + $config['write'];
        }

        return [
            'config' => $config,
            'name' => $this->name,
            'driver' => get_debug_type($this->getDriver()),
            'inTransaction' => $this->inTransaction(),
        ];
    }
}
