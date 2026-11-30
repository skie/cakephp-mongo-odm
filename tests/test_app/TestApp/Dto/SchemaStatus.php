<?php
declare(strict_types=1);

namespace TestApp\Dto;

/**
 * Fixture backed enum for DtoSchemaReader enum inference.
 */
enum SchemaStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
