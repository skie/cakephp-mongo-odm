<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db;

use InvalidArgumentException;

/**
 * Immutable definition of a collection index.
 *
 * Mongo replacement for the `Migrations\Db\Table\Index` value object.
 * Carries the full key map plus options so `DropIndex` stays invertible;
 * unknown option keys throw instead of passing through silently.
 */
final class IndexDefinition
{
    /**
     * Option keys accepted by `fromSpec()`.
     *
     * @var list<string>
     */
    private const ALLOWED_OPTIONS = [
        'unique',
        'sparse',
        'expireAfterSeconds',
        'partialFilterExpression',
        'name',
        'weights',
        'background',
        'bits',
        'max',
        'min',
    ];

    /**
     * Constructor.
     *
     * @param string $collection Collection name
     * @param string $name Index name
     * @param array<string, int|string> $key Index key map
     * @param array<string, mixed> $options Index options
     */
    public function __construct(
        public readonly string $collection,
        public readonly string $name,
        public readonly array $key,
        public readonly array $options = [],
    ) {
    }

    /**
     * Builds a definition from a key spec plus options.
     *
     * Accepts unvalidated user input: unknown option keys throw instead of
     * passing through silently.
     *
     * @param string $collection Collection name
     * @param array<string, int|string>|array<int, string>|string $key Index key map, field list, or field name
     * @param array<mixed> $options Index options
     * @throws \InvalidArgumentException On empty name/key or unknown option
     * @return self
     */
    public static function fromSpec(string $collection, array|string $key, array $options = []): self
    {
        if ($collection === '') {
            throw new InvalidArgumentException('Index definition requires a non-empty collection name.');
        }

        if (is_string($key)) {
            $key = [$key => 1];
        } elseif (array_is_list($key)) {
            $key = array_fill_keys($key, 1);
        }

        $keyMap = [];
        foreach ($key as $field => $direction) {
            if (!is_string($field)) {
                throw new InvalidArgumentException('Index key map must have string field names.');
            }
            $keyMap[$field] = $direction;
        }

        if ($keyMap === []) {
            throw new InvalidArgumentException('Index definition requires a non-empty key map.');
        }

        if (isset($options['type']) && $options['type'] === 'unique' && !isset($options['unique'])) {
            $options['unique'] = true;
            unset($options['type']);
        }

        foreach (array_keys($options) as $option) {
            if (!is_string($option) || !in_array($option, self::ALLOWED_OPTIONS, true)) {
                throw new InvalidArgumentException(sprintf(
                    '"%s" is not a valid index option.',
                    is_string($option) ? $option : var_export($option, true),
                ));
            }
        }

        $name = $options['name'] ?? self::defaultIndexName($keyMap);
        if (!is_string($name) || $name === '') {
            throw new InvalidArgumentException('Index definition requires a non-empty index name.');
        }

        return new self(
            collection: $collection,
            name: $name,
            key: $keyMap,
            options: $options,
        );
    }

    /**
     * Returns driver options for `createIndex()`, including the name.
     *
     * @return array<string, mixed>
     */
    public function toCreateOptions(): array
    {
        return ['name' => $this->name] + $this->options;
    }

    /**
     * Computes the default index name MongoDB generates for a key map.
     *
     * @param array<string, int|string> $key The index key map
     * @return string The generated index name
     */
    public static function defaultIndexName(array $key): string
    {
        $parts = [];
        foreach ($key as $field => $direction) {
            $suffix = match (true) {
                $direction === 1 => '1',
                $direction === -1 => '-1',
                default => (string)$direction,
            };
            $parts[] = $field . '_' . $suffix;
        }

        return implode('_', $parts);
    }
}
