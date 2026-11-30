<?php
declare(strict_types=1);

namespace TestApp\Model\Document;

use Crustum\Mongo\ODM\Attribute\Document as DocumentAttribute;
use Crustum\Mongo\ODM\Attribute\Field;
use Crustum\Mongo\ODM\Document;
use TestApp\Dto\SchemaStatus;

/**
 * Stub document exercising nullable, enum and empty-name `#[Field]` branches.
 */
#[DocumentAttribute(collection: 'schema_reader_stubs')]
#[Field(name: 'nickname', type: 'string', nullable: true)]
#[Field(name: 'status', type: 'enum', enumType: SchemaStatus::class)]
#[Field(type: 'string')]
class SchemaReaderStubDocument extends Document
{
}
