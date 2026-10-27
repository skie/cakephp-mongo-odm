<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake;

use TestApp\Model\Collection\ArticlesCollection;

class FailingCollectionGet
{
    /**
     * @param \TestApp\Model\Collection\ArticlesCollection $articles
     * @return void
     */
    public function run(ArticlesCollection $articles): void
    {
        $articles->get('000000000000000000000001', limit: 10);
        $articles->get('000000000000000000000001', limit: 'abc');
    }
}
