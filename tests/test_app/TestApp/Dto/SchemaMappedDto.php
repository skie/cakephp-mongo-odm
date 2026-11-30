<?php
declare(strict_types=1);

namespace TestApp\Dto;

use Crustum\Mongo\ODM\Attribute\Field;

/**
 * Fixture DTO covering `#[Field]` overrides for DtoSchemaReader.
 */
readonly class SchemaMappedDto
{
    public function __construct(
        #[Field(name: '_id', type: 'objectid')]
        public string $id,
        #[Field(type: 'enum', enumType: SchemaStatus::class)]
        public string $status,
        public string $title,
    ) {
    }
}
