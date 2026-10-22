<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM\Mapping;

use BackedEnum;
use Cake\Utility\Inflector;
use Crustum\Mongo\Database\Schema\CollectionSchema;
use Crustum\Mongo\ODM\Attribute\Document;
use Crustum\Mongo\ODM\Attribute\Field;
use Crustum\Mongo\ODM\Document as DocumentEntity;
use DateTimeInterface;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Derives a CollectionSchema + TypeMap from a concrete Document class.
 *
 * This is optional sugar. The canonical CakePHP carrier is the Collection +
 * database introspection; `#[Document]` / `#[Field]` attributes on the document
 * class let the collection derive its schema when MongoDB has no validator.
 *
 * Fields come from two levels. Class-level repeatable `#[Field]` attributes
 * are the `bake documents` output (regenerated from the live schema, doc 25)
 * and stay valid. Property-level declarations are read from the native
 * reflection type, optionally refined by `#[Field]` on the property itself;
 * on a name conflict the property level wins:
 *
 * ```php
 * #[Document(collection: 'users')]
 * #[Field(name: 'username', type: 'string', nullable: false)]
 * class User extends Document
 * {
 *     #[Field(type: 'objectId', primaryKey: true)]
 *     protected ObjectId $_id;
 *
 *     protected string $name;
 *
 *     protected ?string $nickname;
 * }
 * ```
 *
 * Only reflection metadata is consumed — values are never read, so property
 * hooks cannot fire during schema derivation, while runtime get/set keeps
 * flowing through hooks unchanged.
 *
 * @see docs/reference/11-entity-type-sugar.md
 */
class DocumentSchemaReader
{
    /**
     * @var array<string, array<string, array<string, mixed>|string>>
     */
    protected static array $cache = [];

    /**
     * Read a Document class into a CollectionSchema.
     *
     * @param class-string $documentClass The Document class to read
     * @param string|null  $name          Collection name; defaults to `#[Document]` collection or tableized basename
     * @return \Crustum\Mongo\Database\Schema\CollectionSchema
     */
    public static function read(string $documentClass, ?string $name = null): CollectionSchema
    {
        $name ??= self::collectionName($documentClass);

        return CollectionSchema::fromFields($name, self::fields($documentClass));
    }

    /**
     * Returns the field definition map for a Document class.
     *
     * Class-level `#[Field]` attributes form the base layer; property-level
     * declarations are applied on top so a property wins on name conflict.
     *
     * @param class-string $documentClass The Document class to read
     * @return array<string, array<string, mixed>|string>
     */
    public static function fields(string $documentClass): array
    {
        if (isset(self::$cache[$documentClass])) {
            return self::$cache[$documentClass];
        }

        $fields = [];
        $reflection = new ReflectionClass($documentClass);

        foreach ($reflection->getAttributes(Field::class) as $attr) {
            /** @var \Crustum\Mongo\ODM\Attribute\Field $fieldAttr */
            $fieldAttr = $attr->newInstance();
            $name = $fieldAttr->name() ?? '';

            if ($name === '') {
                continue;
            }

            $definition = [
                'type' => $fieldAttr->type() ?? 'raw',
                'null' => $fieldAttr->nullable(),
            ];

            if ($fieldAttr->enumType()) {
                $definition['enumType'] = $fieldAttr->enumType();
            }

            $fields[$name] = $definition;
        }

        foreach ($reflection->getProperties() as $prop) {
            if ($prop->isStatic()) {
                continue;
            }

            $declaring = $prop->getDeclaringClass()->getName();
            if ($declaring === DocumentEntity::class || !is_subclass_of($declaring, DocumentEntity::class)) {
                // Storage and infrastructure props introduced at or above the
                // base Document (EntityTrait fields, embeddedParent, readOnly)
                // are never schema fields.
                continue;
            }

            foreach (self::propToField($prop) as $name => $definition) {
                $fields[$name] = $definition;
            }
        }

        return self::$cache[$documentClass] = $fields;
    }

    /**
     * Build a single field definition from a declared property.
     *
     * The native reflection type is the source of truth unless `#[Field]`
     * overrides it; nullability follows the native type, with an explicit
     * `#[Field(nullable: true)]` widening a non-nullable native.
     *
     * @param \ReflectionProperty $prop The property to analyze
     * @return array<string, array<string, mixed>|string>
     */
    protected static function propToField(ReflectionProperty $prop): array
    {
        $fieldAttr = null;
        foreach ($prop->getAttributes(Field::class) as $attr) {
            /** @var \Crustum\Mongo\ODM\Attribute\Field $fieldAttr */
            $fieldAttr = $attr->newInstance();
        }

        $type = $fieldAttr?->type() ?? self::inferType($prop);
        $name = $fieldAttr?->name() ?? $prop->getName();

        $nativeType = $prop->getType();
        $nullable = $nativeType?->allowsNull() ?? true;
        if ($fieldAttr?->nullable() ?? false) {
            $nullable = true;
        }

        $definition = [
            'type' => $type,
            'null' => $nullable,
        ];

        if ($type === 'enum' && $fieldAttr?->enumType()) {
            $definition['enumType'] = $fieldAttr->enumType();
        }

        if ($fieldAttr?->primaryKey() ?? false) {
            $definition['primaryKey'] = true;
        }

        if ($fieldAttr?->notSaved() ?? false) {
            $definition['notSaved'] = true;
        }

        return [$name => $definition];
    }

    /**
     * Infer a TypeFactory name from the property type hint.
     *
     * Mirrors `DtoSchemaReader::inferType()` for constructor parameters.
     *
     * @param \ReflectionProperty $prop The property to analyze
     * @return string
     */
    protected static function inferType(ReflectionProperty $prop): string
    {
        $type = $prop->getType();

        if ($type instanceof ReflectionNamedType) {
            if ($type->isBuiltin()) {
                return match ($type->getName()) {
                    'string' => 'string',
                    'int' => 'integer',
                    'float' => 'float',
                    'bool' => 'boolean',
                    'array' => 'collection',
                    'mixed' => 'raw',
                    default => 'raw',
                };
            }

            $className = $type->getName();
            if (is_a($className, BackedEnum::class, true)) {
                return 'enum';
            }

            if (is_a($className, ObjectId::class, true)) {
                return 'objectid';
            }

            if (is_a($className, Decimal128::class, true)) {
                return 'decimal128';
            }

            if (is_a($className, UTCDateTime::class, true) || is_a($className, DateTimeInterface::class, true)) {
                return 'date';
            }

            return 'object';
        }

        return 'raw';
    }

    /**
     * Derive a collection name from a Document class and its `#[Document]` attribute.
     *
     * @param class-string $documentClass The Document class
     * @return string
     */
    protected static function collectionName(string $documentClass): string
    {
        $reflection = new ReflectionClass($documentClass);
        $documentAttr = $reflection->getAttributes(Document::class);
        if ($documentAttr !== []) {
            /** @var \Crustum\Mongo\ODM\Attribute\Document $attr */
            $attr = $documentAttr[0]->newInstance();
            if ($attr->collection() !== null) {
                return $attr->collection();
            }
        }

        $basename = substr($documentClass, (int)strrpos($documentClass, '\\') + 1);

        return Inflector::tableize($basename);
    }

    /**
     * Clear the reflection cache.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
