<?php
declare(strict_types=1);

namespace TestApp\Dto;

/**
 * Fixture DTO covering builtin type inference for DtoSchemaReader.
 */
readonly class SchemaBuiltinsDto
{
    /**
     * @param list<string> $tags Tag list.
     */
    public function __construct(
        public string $name,
        public int $age,
        public float $score,
        public bool $active,
        public array $tags,
        public mixed $raw,
        public ?string $nickname = null,
    ) {
    }
}
