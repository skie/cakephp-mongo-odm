<?php
declare(strict_types=1);

namespace Crustum\Mongo\ODM\Attribute;

use Attribute;

/**
 * Declares a field mapping on a Document or DTO.
 *
 * On a concrete `Document` class the attribute is repeatable at class level
 * (the `bake documents` output) and can also refine individual properties:
 * the property level wins on name conflict, and a bare typed property
 * without the attribute is inferred from its native type by
 * `DocumentSchemaReader`:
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
 * }
 * ```
 *
 * On a DTO the attribute can be placed on a promoted constructor parameter to
 * map the Mongo field name or override the inferred type:
 *
 * ```php
 * readonly class UserDto
 * {
 *     public function __construct(
 *         #[Field(name: '_id', type: 'objectId')]
 *         public string $id,
 *         public string $username,
 *     ) {
 *     }
 * }
 * ```
 *
 * @see docs/reference/11-entity-type-sugar.md
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class Field
{
    /**
     * @param string|null        $name       BSON field name; defaults to the property/parameter name
     * @param string|null        $type       TypeFactory type name; defaults to inferred from the PHP type
     * @param bool               $nullable   Whether the field may be null
     * @param bool               $primaryKey Marks the `_id` / identifier field
     * @param bool               $notSaved   Never persisted, never read from the database
     * @param class-string|null  $enumType   Backed enum class used for enum casting
     */
    public function __construct(
        protected ?string $name = null,
        protected ?string $type = null,
        protected bool $nullable = false,
        protected bool $primaryKey = false,
        protected bool $notSaved = false,
        protected ?string $enumType = null,
    ) {
    }

    /**
     * BSON field name.
     *
     * @return string|null
     */
    public function name(): ?string
    {
        return $this->name;
    }

    /**
     * TypeFactory type name.
     *
     * @return string|null
     */
    public function type(): ?string
    {
        return $this->type;
    }

    /**
     * Whether the field may be null.
     *
     * @return bool
     */
    public function nullable(): bool
    {
        return $this->nullable;
    }

    /**
     * Whether this is the primary key field.
     *
     * @return bool
     */
    public function primaryKey(): bool
    {
        return $this->primaryKey;
    }

    /**
     * Whether the field is never persisted.
     *
     * @return bool
     */
    public function notSaved(): bool
    {
        return $this->notSaved;
    }

    /**
     * Backed enum class used for enum casting.
     *
     * @return class-string|null
     */
    public function enumType(): ?string
    {
        return $this->enumType;
    }
}
