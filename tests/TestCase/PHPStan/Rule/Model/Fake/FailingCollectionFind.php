<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Rule\Model\Fake;

use TestApp\Model\Collection\ArticlesCollection;

class FailingCollectionFind
{
    /**
     * @param \TestApp\Model\Collection\ArticlesCollection $articles
     * @return void
     */
    public function run(ArticlesCollection $articles): void
    {
        $articles->find('list', limit: 10);
        $articles->find('list', limit: 'abc');
    }
}
