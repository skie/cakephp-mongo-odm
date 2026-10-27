<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Type;

use Cake\Datasource\EntityInterface;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\PHPStan\Traits\BaseMongoRegistryReturnTrait;
use Crustum\Mongo\PHPStan\Traits\CollectionReferenceTrait;
use Crustum\Mongo\PHPStan\Traits\DocumentClassFromCollectionClassTrait;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Narrows `BaseCollection::get/newDocument/newDocuments/newEmptyDocument/
 * findOrCreate` (and the `newEntity*` compat aliases) to the collection's
 * document class.
 */
class CollectionEntityDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    use BaseMongoRegistryReturnTrait;
    use DocumentClassFromCollectionClassTrait;
    use CollectionReferenceTrait;

    /**
     * @var class-string
     */
    private string $className;

    /**
     * @var array<string>
     */
    private array $methodNames = [
        'get',
        'newDocument',
        'newDocuments',
        'newEmptyDocument',
        'findOrCreate',
        'newEntity',
        'newEntities',
        'newEmptyEntity',
    ];

    /**
     * @var string
     */
    protected string $defaultClass;

    /**
     * @var string
     */
    protected string $namespaceFormat;

    private readonly MongoNameRegistry $mongoNameRegistry;

    /**
     * @param class-string $className The target className.
     */
    public function __construct(string $className, ?MongoNameRegistry $mongoNameRegistry = null)
    {
        $this->className = $className;
        $this->defaultClass = EntityInterface::class;
        $this->namespaceFormat = '%s\\Model\\Document\\%s';
        $this->mongoNameRegistry = $mongoNameRegistry ?? MongoNameRegistry::instance();
    }

    /**
     * @inheritDoc
     */
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array($methodReflection->getName(), $this->methodNames, true);
    }

    /**
     * @throws \PHPStan\ShouldNotHappenException
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $className = $this->getReferenceClass($scope, $methodCall);
        if ($className === null || $className === BaseCollection::class) {
            return null;
        }

        $documentClass = $this->getDocumentClassByCollectionClass($className);

        if ($documentClass !== null && class_exists($documentClass)) {
            if (in_array($methodReflection->getName(), ['newDocuments', 'newEntities'], true)) {
                return new ArrayType(new IntegerType(), new ObjectType($documentClass));
            }

            return new ObjectType($documentClass);
        }

        return null;
    }
}
