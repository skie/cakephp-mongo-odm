<?php
declare(strict_types=1);

namespace TestApp\Model\Document;

use Crustum\Mongo\ODM\Attribute\Embedded;
use Crustum\Mongo\ODM\Document;

/**
 * Stub document carrying `#[Embedded]` without an explicit key.
 */
#[Embedded]
class EmbeddedKeyStubDocument extends Document
{
}
