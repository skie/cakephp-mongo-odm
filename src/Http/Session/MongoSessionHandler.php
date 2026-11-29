<?php
declare(strict_types=1);

namespace Crustum\Mongo\Http\Session;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Locator\LocatorAwareTrait;
use MongoDB\BSON\Binary;
use SessionHandlerInterface;
use Throwable;
use UnexpectedValueException;

use function Crustum\Mongo\Database\Expression\greaterThanOrEquals;
use function Crustum\Mongo\Database\Expression\lessThan;

/**
 * MongoDB session save handler.
 *
 * @inspired-by \Cake\Http\Session\DatabaseSession
 */
class MongoSessionHandler implements SessionHandlerInterface
{
    use LocatorAwareTrait;

    /**
     * Reference to the collection handling the session data.
     *
     * @var \Crustum\Mongo\ODM\BaseCollection
     */
    protected BaseCollection $collection;

    /**
     * Number of seconds to mark the session as expired.
     *
     * @var int
     */
    protected int $timeout;

    /**
     * Constructor. Looks at Session configuration information and
     * sets up the session collection.
     *
     * @param array<string, mixed> $config The configuration for this engine. It requires the 'model'
     * key to be present corresponding to the Collection to use for managing the sessions.
     */
    public function __construct(array $config = [])
    {
        if (isset($config['collectionLocator'])) {
            $this->setCollectionLocator($config['collectionLocator']);
        }

        $collectionLocator = $this->getCollectionLocator();

        if (empty($config['model'])) {
            $config = $collectionLocator->exists('Sessions')
                ? []
                : ['collection' => 'sessions', 'allowFallbackClass' => true];
            $collection = $collectionLocator->get('Sessions', $config);
            if (!$collection instanceof BaseCollection) {
                throw new UnexpectedValueException(
                    'The `Sessions` alias must resolve to a `Crustum\Mongo\ODM\BaseCollection` instance.',
                );
            }

            $this->collection = $collection;
            $this->ensureSessionSchema();
        } else {
            $collection = $collectionLocator->get($config['model']);
            if (!$collection instanceof BaseCollection) {
                throw new UnexpectedValueException(sprintf(
                    'The `%s` alias must resolve to a `Crustum\Mongo\ODM\BaseCollection` instance.',
                    $config['model'],
                ));
            }

            $this->collection = $collection;
        }

        $this->timeout = (int)ini_get('session.gc_maxlifetime');
    }

    /**
     * Returns the collection handling the session data.
     *
     * @return \Crustum\Mongo\ODM\BaseCollection
     */
    public function getCollection(): BaseCollection
    {
        return $this->collection;
    }

    /**
     * Set the timeout value for sessions.
     *
     * Primarily used in testing.
     *
     * @param int $timeout The timeout duration.
     * @return $this
     */
    public function setTimeout(int $timeout): static
    {
        $this->timeout = $timeout;

        return $this;
    }

    /**
     * Method called on open of a database session.
     *
     * @param string $path The path where to store/retrieve the session.
     * @param string $name The session name.
     * @return bool Success
     */
    public function open(string $path, string $name): bool
    {
        return true;
    }

    /**
     * Method called on close of a database session.
     *
     * @return bool Success
     */
    public function close(): bool
    {
        return true;
    }

    /**
     * Method used to read from a database session.
     *
     * Expired documents are filtered server-side (`expires >= time()`),
     * so a session past its timeout reads as empty without waiting for
     * `gc()`. That is the only deliberate deviation from core, which relies
     * on `gc()` alone.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @return string|false Session data or false if it does not exist.
     */
    public function read(string $id): string|false
    {
        $pkField = $this->collection->getPrimaryKey();
        assert(is_string($pkField));
        $result = $this->collection
            ->unhydratedFind()
            ->select(['data'])
            ->where([$pkField => $id, 'expires' => greaterThanOrEquals(time())])
            ->first();

        if (!$result) {
            return '';
        }

        $data = $result['data'] ?? null;
        if ($data instanceof Binary) {
            return (string)$data;
        }

        if (is_string($data)) {
            return $data;
        }

        if (is_resource($data)) {
            $session = stream_get_contents($data);

            if ($session === false) {
                return '';
            }

            return $session;
        }

        return '';
    }

    /**
     * Helper function called on write for database sessions.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @param string $data The data to be saved.
     * @return bool True for successful write, false otherwise.
     */
    public function write(string $id, string $data): bool
    {
        if ($id === '' || $id === '0') {
            return false;
        }

        /** @var string $pkField */
        $pkField = $this->collection->getPrimaryKey();
        $session = $this->collection->newEntity([
            $pkField => $id,
            'data' => $data,
            'expires' => time() + $this->timeout,
        ], ['patchableFields' => [$pkField => true]]);

        return (bool)$this->collection->save($session);
    }

    /**
     * Method called on the destruction of a database session.
     *
     * @param string $id ID that uniquely identifies session in database.
     * @return bool True for successful delete, false otherwise.
     */
    public function destroy(string $id): bool
    {
        /** @var string $pkField */
        $pkField = $this->collection->getPrimaryKey();
        $this->collection->deleteAll([$pkField => $id]);

        return true;
    }

    /**
     * Helper function called on gc for database sessions.
     *
     * @param int $max_lifetime Sessions that have not updated for the last maxlifetime seconds will be removed.
     * @return int|false The number of deleted sessions on success, or false on failure.
     */
    public function gc(int $max_lifetime): int|false
    {
        return $this->collection->deleteAll(['expires' => lessThan(time())]);
    }

    /**
     * Ensures the fallback sessions collection describes string ids.
     *
     * @return void
     */
    protected function ensureSessionSchema(): void
    {
        try {
            $schema = $this->collection->getSchema();
            if ($schema->getColumnType('_id') === 'string') {
                $this->ensureSessionValidator();

                return;
            }

            $fields = [];
            foreach ($schema->columns() as $name) {
                $fields[$name] = ['type' => $schema->getColumnType($name) ?? 'string'];
            }

            $fields['_id'] = ['type' => 'string'];

            $this->collection->setSchemaFromArray($fields);
        } catch (Throwable) {
            return;
        }

        $this->ensureSessionValidator();
    }

    /**
     * Persists the sessions `$jsonSchema` validator when missing.
     *
     * @return void
     */
    protected function ensureSessionValidator(): void
    {
        $connection = $this->collection->getConnection();
        if (!$connection instanceof Connection) {
            return;
        }

        $name = $this->collection->getCollection();

        $needsValidator = true;
        try {
            $live = $connection->getSchemaCollection()->describe($name);
            $needsValidator = $live->getColumnType('_id') !== 'string';
        } catch (Throwable) {
            return;
        }

        if (!$needsValidator) {
            return;
        }

        $validator = ['$jsonSchema' => [
            'bsonType' => 'object',
            'properties' => [
                '_id' => ['bsonType' => 'string'],
            ],
        ]];

        try {
            $database = $connection->getDatabase();
            $exists = false;
            foreach ($database->listCollections(['filter' => ['name' => $name]]) as $info) {
                unset($info);
                $exists = true;
                break;
            }

            if (!$exists) {
                $database->createCollection($name, ['validator' => $validator]);
            } else {
                $database->command(['collMod' => $name, 'validator' => $validator]);
            }
        } catch (Throwable) {
            return;
        }
    }
}
