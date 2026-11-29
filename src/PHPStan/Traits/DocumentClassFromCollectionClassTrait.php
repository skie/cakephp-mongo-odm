<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Traits;

use Cake\Utility\Inflector;

/**
 * Resolves the document class FQCN that belongs to a given collection class
 * FQCN, using the ODM convention
 * (`Foo\Model\Collection\ArticlesCollection` to `Foo\Model\Document\Article`).
 */
trait DocumentClassFromCollectionClassTrait
{
    /**
     * @param string $className Fully-qualified collection class name.
     * @return string|null Fully-qualified document class name, or null if the
     *  input does not match the `*\Model\Collection\*Collection` convention.
     */
    protected function getDocumentClassByCollectionClass(string $className): ?string
    {
        $parts = explode('\\', $className);
        $count = count($parts);
        $nameIndex = $count - 1;
        $folderIndex = $count - 2;
        if ($count < 3 || $parts[$folderIndex] !== 'Collection') {
            return null;
        }

        $name = str_replace('Collection', '', $parts[$nameIndex]);
        $name = Inflector::singularize($name);
        $parts[$folderIndex] = 'Document';
        $parts[$nameIndex] = $name;

        return implode('\\', $parts);
    }
}
