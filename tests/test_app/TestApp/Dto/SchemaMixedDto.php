<?php
declare(strict_types=1);

namespace TestApp\Dto;

/**
 * Fixture DTO covering union and untyped parameters for DtoSchemaReader.
 */
class SchemaMixedDto
{
    /**
     * @param string|int $code Union-typed field.
     * @param mixed $anything Untyped field.
     */
    public function __construct(
        public string|int $code,
        public $anything,
    ) {
    }
}
