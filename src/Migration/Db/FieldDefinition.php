<?php
declare(strict_types=1);

namespace Crustum\Mongo\Migration\Db;

use InvalidArgumentException;

/**
 * Immutable definition of a collection field.
 *
 * Mongo replacement for the `Migrations\Db\Table\Column` value object.
 * Only Mongo-meaningful options are accepted; unknown option keys and unknown
 * types throw instead of silently defaulting (see plan doc 82, M1).
 */
final class FieldDefinition
{
    /**
     * Option keys accepted by `fromOptions()`.
     *
     * @var list<string>
     */
    private const ALLOWED_OPTIONS = [
        'null',
        'default',
        'items',
        'properties',
        'enum',
        'description',
        'required',
        'length',
        'precision',
        'scale',
    ];

    /**
     * Canonical Mongo type names accepted by `fromOptions()`.
     *
     * Union of `Database\Type\TypeFactory` keys (lowercased) plus bake
     * aliases from `Migration\Util\ColumnParser` (`tinyinteger`,
     * `smallinteger`, `biginteger`, `int`, `bool`, `double`, `char`).
     * Anything else throws; unlike `TypeFactory::build()` there is no
     * silent fallback to `string` at migration time.
     *
     * @var list<string>
     */
    private const ALLOWED_TYPES = [
        'string',
        'char',
        'text',
        'uuid',
        'nativeuuid',
        'objectid',
        'object_id',
        'id',
        'integer',
        'int',
        'tinyinteger',
        'smallinteger',
        'biginteger',
        'autoincrement',
        'auto_increment',
        'int64',
        'float',
        'double',
        'decimal',
        'decimal128',
        'boolean',
        'bool',
        'datetime',
        'date_immutable',
        'date',
        'time',
        'timestamp',
        'binary',
        'bin_uuid',
        'bin_uuid_rfc4122',
        'bin_md5',
        'bin_func',
        'bin_bytearray',
        'bin_custom',
        'json',
        'hash',
        'array',
        'collection',
        'raw',
        'key',
        'keytype',
        'vector_float32',
        'vector_int8',
        'vector_packed_bit',
    ];

    /**
     * Constructor.
     *
     * @param string $name Field name
     * @param string $type Canonical Mongo type name
     * @param bool $nullable Whether the field accepts null
     * @param mixed $default Default value, if any
     * @param array<string, mixed>|null $items Array-items schema, if any
     * @param array<string, mixed>|null $properties Object-properties schema, if any
     * @param list<mixed>|null $enum Allowed values, if any
     * @param string|null $description Field description, if any
     * @param bool $required Whether the field is required
     * @param array<int>|int|null $length Length or precision/scale pair, if any
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable = false,
        public readonly mixed $default = null,
        public readonly ?array $items = null,
        public readonly ?array $properties = null,
        public readonly ?array $enum = null,
        public readonly ?string $description = null,
        public readonly bool $required = false,
        public readonly int|array|null $length = null,
    ) {
    }

    /**
     * Builds a definition from an action-style options array.
     *
     * Accepts unvalidated user input: unknown option keys and unknown types
     * throw instead of defaulting silently.
     *
     * @param string $name Field name
     * @param string $type Canonical Mongo type name
     * @param array<mixed> $options Field options
     * @throws \InvalidArgumentException On unknown option key or unknown type
     * @return self
     */
    public static function fromOptions(string $name, string $type, array $options = []): self
    {
        foreach (array_keys($options) as $key) {
            if (!is_string($key) || !in_array($key, self::ALLOWED_OPTIONS, true)) {
                throw new InvalidArgumentException(sprintf(
                    '"%s" is not a valid field option.',
                    is_string($key) ? $key : var_export($key, true),
                ));
            }
        }

        if (!in_array(strtolower($type), self::ALLOWED_TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid field type.',
                $type,
            ));
        }

        $length = $options['length'] ?? null;
        if ($length === null && isset($options['precision'])) {
            $length = isset($options['scale'])
                ? [(int)$options['precision'], (int)$options['scale']]
                : (int)$options['precision'];
        }

        return new self(
            name: $name,
            type: $type,
            nullable: (bool)($options['null'] ?? false),
            default: $options['default'] ?? null,
            items: isset($options['items']) && is_array($options['items']) ? $options['items'] : null,
            properties: isset($options['properties']) && is_array($options['properties'])
                ? $options['properties']
                : null,
            enum: isset($options['enum']) && is_array($options['enum']) ? array_values($options['enum']) : null,
            description: isset($options['description']) ? (string)$options['description'] : null,
            required: (bool)($options['required'] ?? false),
            length: is_array($length) ? array_values($length) : $length,
        );
    }

    /**
     * Emits action-style options for this definition.
     *
     * Round-trips through `AddField::fromDefinition()` and
     * `ChangeField::fromDefinition()`.
     *
     * @return array<string, mixed>
     */
    public function toOptions(): array
    {
        $options = ['null' => $this->nullable];
        if ($this->default !== null) {
            $options['default'] = $this->default;
        }
        foreach (['items', 'properties', 'enum', 'description'] as $key) {
            if ($this->{$key} !== null) {
                $options[$key] = $this->{$key};
            }
        }
        if ($this->required) {
            $options['required'] = true;
        }
        if ($this->length !== null) {
            if (is_array($this->length)) {
                $options['precision'] = $this->length[0];
                if (isset($this->length[1])) {
                    $options['scale'] = $this->length[1];
                }
            } else {
                $options['length'] = $this->length;
            }
        }

        return $options;
    }

    /**
     * Emits the `$jsonSchema` property definition for this field.
     *
     * @return array<string, mixed>
     */
    public function toJsonSchemaProperty(): array
    {
        $bsonType = self::bsonType($this->type);
        if ($this->nullable) {
            $bsonType = [$bsonType, 'null'];
        }

        $definition = ['bsonType' => $bsonType];

        foreach (['items' => $this->items, 'properties' => $this->properties, 'enum' => $this->enum] as $key => $value) {
            if (is_array($value)) {
                $definition[$key] = $value;
            }
        }

        if ($this->description !== null) {
            $definition['description'] = $this->description;
        }

        return $definition;
    }

    /**
     * Maps a canonical Mongo type to a BSON type spelling for `$jsonSchema`.
     *
     * @param string $type Canonical type name
     * @return string BSON type spelling
     */
    public static function bsonType(string $type): string
    {
        return match (strtolower($type)) {
            'objectid', 'object_id' => 'objectId',
            'integer', 'int', 'tinyinteger', 'smallinteger', 'autoincrement', 'auto_increment' => 'int',
            'int64' => 'long',
            'float', 'double' => 'double',
            'decimal', 'decimal128' => 'decimal',
            'boolean', 'bool' => 'bool',
            'date', 'datetime', 'date_immutable', 'time' => 'date',
            'timestamp' => 'timestamp',
            'binary', 'bin_uuid', 'bin_uuid_rfc4122', 'bin_md5', 'bin_func', 'bin_bytearray', 'bin_custom',
            'vector_float32', 'vector_int8', 'vector_packed_bit' => 'binData',
            'uuid', 'nativeuuid' => 'string',
            'hash', 'object', 'key', 'keytype' => 'object',
            'array', 'collection' => 'array',
            default => 'string',
        };
    }
}
