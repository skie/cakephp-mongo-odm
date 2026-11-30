<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db\Adapter;

use Crustum\Mongo\Database\Connection;
use Crustum\Mongo\Migration\Migration\ManagerFactory;
use RuntimeException;

/**
 * Registry for migration adapters and adapter wrappers.
 *
 * Third-party code registers custom adapters/wrappers by name; the `mongo`,
 * `record`, and `timed` built-ins are always available. Manual construction
 * (`new CakeMongoAdapter($connection)`) stays fully supported — this factory
 * only centralizes name-based resolution.
 *
 * @inspired-by \Migrations\Db\Adapter\AdapterFactory
 */
class AdapterFactory
{
    /**
     * Singleton instance.
     *
     * @var static|null
     */
    protected static ?self $instance = null;

    /**
     * Adapter creators keyed by name.
     *
     * @var array<string, callable|string>
     */
    protected array $adapters = [];

    /**
     * Wrapper classes keyed by name.
     *
     * @var array<string, class-string<\Crustum\Mongo\Migration\Db\Adapter\WrapperInterface>>
     */
    protected array $wrappers = [];

    /**
     * Returns the singleton instance with built-ins registered.
     *
     * @return static
     */
    public static function instance(): static
    {
        if (!static::$instance instanceof AdapterFactory) {
            $factory = new static();
            $factory->registerAdapter('mongo', static fn(array $options): AdapterInterface => (new ManagerFactory([]))->createAdapter($options));
            $factory->registerWrapper('record', RecordingAdapter::class);
            $factory->registerWrapper('timed', TimedOutputAdapter::class);
            static::$instance = $factory;
        }

        return static::$instance;
    }

    /**
     * Registers an adapter creator.
     *
     * @param string $name Adapter name
     * @param callable|string $adapter Creator callable or class implementing `AdapterInterface`
     * @throws \RuntimeException When a class name does not implement `AdapterInterface`
     * @return void
     */
    public function registerAdapter(string $name, callable|string $adapter): void
    {
        if (is_string($adapter) && !is_subclass_of($adapter, AdapterInterface::class)) {
            throw new RuntimeException(sprintf(
                'Adapter class `%s` must implement `%s`',
                $adapter,
                AdapterInterface::class,
            ));
        }

        $this->adapters[$name] = $adapter;
    }

    /**
     * Resolves an adapter by name.
     *
     * @param string $name Adapter name
     * @param array<string, mixed> $options Adapter options
     * @throws \RuntimeException When the adapter is not registered
     * @return \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface
     */
    public function getAdapter(string $name, array $options): AdapterInterface
    {
        if (!isset($this->adapters[$name])) {
            throw new RuntimeException(sprintf('Adapter "%s" has not been registered', $name));
        }

        $creator = $this->adapters[$name];
        if (is_string($creator)) {
            $connection = $options['connection'] ?? null;
            if (!$connection instanceof Connection) {
                throw new RuntimeException(sprintf(
                    'Adapter "%s" requires a `%s` instance under the "connection" option.',
                    $name,
                    Connection::class,
                ));
            }

            $instance = new $creator($connection);
            if (!$instance instanceof AdapterInterface) {
                throw new RuntimeException(sprintf(
                    'Adapter class `%s` must implement `%s`',
                    $creator,
                    AdapterInterface::class,
                ));
            }

            return $instance;
        }

        $result = $creator($options);
        if (!$result instanceof AdapterInterface) {
            throw new RuntimeException(sprintf(
                'Adapter "%s" did not return an `%s` instance.',
                $name,
                AdapterInterface::class,
            ));
        }

        return $result;
    }

    /**
     * Registers a wrapper class.
     *
     * @param string $name Wrapper name
     * @param string $wrapper Class implementing `WrapperInterface`
     * @throws \RuntimeException When the class does not implement `WrapperInterface`
     * @return void
     */
    public function registerWrapper(string $name, string $wrapper): void
    {
        if (!is_subclass_of($wrapper, WrapperInterface::class)) {
            throw new RuntimeException(sprintf(
                'Wrapper class `%s` must implement `%s`',
                $wrapper,
                WrapperInterface::class,
            ));
        }

        $this->wrappers[$name] = $wrapper;
    }

    /**
     * Resolves a wrapper by name.
     *
     * @param string $name Wrapper name
     * @param \Crustum\Mongo\Migration\Db\Adapter\AdapterInterface $adapter Inner adapter
     * @throws \RuntimeException When the wrapper is not registered
     * @return \Crustum\Mongo\Migration\Db\Adapter\WrapperInterface
     */
    public function getWrapper(string $name, AdapterInterface $adapter): WrapperInterface
    {
        $class = $this->getWrapperClass($name);

        return new $class($adapter);
    }

    /**
     * Returns the wrapper class for a name.
     *
     * @param string $name Wrapper name
     * @throws \RuntimeException When the wrapper is not registered
     * @return class-string<\Crustum\Mongo\Migration\Db\Adapter\WrapperInterface>
     */
    protected function getWrapperClass(string $name): string
    {
        if (!isset($this->wrappers[$name])) {
            throw new RuntimeException(sprintf('Wrapper "%s" has not been registered', $name));
        }

        return $this->wrappers[$name];
    }
}
