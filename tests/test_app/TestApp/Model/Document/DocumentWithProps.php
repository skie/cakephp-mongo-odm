<?php
declare(strict_types=1);

namespace TestApp\Model\Document;

use Crustum\Mongo\ODM\Document;
use MongoDB\BSON\ObjectId;

/**
 * Document with concrete typed properties, Mongo adaptation of Cake's
 * `TestApp\Model\Entity\UserWithProps`.
 *
 * The identity is the native `ObjectId $_id` (not an int `id`), and the
 * remaining props exercise nullable vs uninitialized `has()` semantics.
 */
class DocumentWithProps extends Document
{
    // Props intentionally have no defaults: the tests pin nullable vs
    // uninitialized `has()` semantics, so rector must not add `= null` here.
    protected ObjectId $_id;

    protected string $name;

    protected ?string $username;

    protected ?string $password;

    protected ?array $articles;
}
