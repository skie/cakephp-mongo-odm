<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Utility;

use PHPStan\Reflection\ReflectionProvider;

use function Cake\Core\pluginSplit;

/**
 * Resolves short (`Articles`) and plugin-prefixed (`Plugin.Articles`) names
 * to fully-qualified collection, document, behavior and mailer class names.
 *
 * Mirrors `CakeDC\PHPStan\Utility\CakeNameRegistry` for the ODM naming
 * conventions (`Model\Collection\*Collection`, `Model\Document\*`).
 * Self-contained: this package must not depend on `cakedc/cakephp-phpstan`
 * at runtime (it is `require-dev` only).
 */
class MongoNameRegistry
{
    /**
     * @param string $appNamespace The application's namespace.
     */
    public function __construct(
        private readonly string $appNamespace,
        private readonly ?ReflectionProvider $reflectionProvider = null,
    ) {
    }

    /**
     * @param string $appNamespace The application's namespace.
     */
    public static function instance(string $appNamespace = 'App'): self
    {
        return new self($appNamespace);
    }

    /**
     * @param string $baseName
     * @return array{string|null, string}
     */
    protected static function pluginSplit(string $baseName): array
    {
        return pluginSplit($baseName);
    }

    /**
     * @param string $baseName
     * @param array<string>|string $namespaceFormat
     */
    public function getClassName(string $baseName, string|array $namespaceFormat): ?string
    {
        if (str_contains($baseName, '\\')) {
            return $this->hasClass($baseName) ? $baseName : null;
        }

        [$plugin, $name] = static::pluginSplit($baseName);
        $prefixes = $plugin !== null ? [$plugin] : [$this->appNamespace, 'Cake'];
        $namespaceFormat = (array)$namespaceFormat;
        foreach ($namespaceFormat as $format) {
            foreach ($prefixes as $prefix) {
                $namespace = str_replace('/', '\\', $prefix);
                $className = sprintf($format, $namespace, $name);
                if ($this->hasClass($className)) {
                    return $className;
                }
            }
        }

        return null;
    }

    /**
     * @param string $className
     */
    private function hasClass(string $className): bool
    {
        return $this->reflectionProvider?->hasClass($className) ?? class_exists($className);
    }

    /**
     * @param string $name
     */
    public function getCollectionClassName(string $name): ?string
    {
        return $this->getClassName($name, [
            '%s\\Model\\Collection\\%sCollection',
        ]);
    }

    /**
     * Mirrors `BehaviorRegistry::className()`: app/plugin
     * `Model/MongoBehavior/*Behavior`, then `ODM/Behavior/*Behavior`, then
     * the behaviors shipped with this package.
     *
     * @param string $name
     */
    public function getBehaviorClassName(string $name): ?string
    {
        $className = $this->getClassName($name, [
            '%s\\Model\\MongoBehavior\\%sBehavior',
            '%s\\ODM\\Behavior\\%sBehavior',
        ]);
        if ($className !== null) {
            return $className;
        }

        $candidate = 'Crustum\\Mongo\\ODM\\Behavior\\' . $name . 'Behavior';

        return $this->hasClass($candidate) ? $candidate : null;
    }

    /**
     * @param string $name
     */
    public function getMailerClassName(string $name): ?string
    {
        return $this->getClassName($name, [
            '%s\\Mailer\\%sMailer',
        ]);
    }
}
