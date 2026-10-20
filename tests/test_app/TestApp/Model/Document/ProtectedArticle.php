<?php
declare(strict_types=1);

namespace TestApp\Model\Document;

use Crustum\Mongo\ODM\Document;

class ProtectedArticle extends Document
{
    protected array $patchable = [
        'title' => true,
        'body' => true,
    ];
}
