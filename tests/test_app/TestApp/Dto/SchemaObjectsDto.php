<?php
declare(strict_types=1);

namespace TestApp\Dto;

use DateTimeImmutable;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use stdClass;

/**
 * Fixture DTO covering object type inference for DtoSchemaReader.
 */
readonly class SchemaObjectsDto
{
    public function __construct(
        public ObjectId $id,
        public Decimal128 $price,
        public UTCDateTime $created,
        public DateTimeImmutable $updated,
        public stdClass $meta,
    ) {
    }
}
