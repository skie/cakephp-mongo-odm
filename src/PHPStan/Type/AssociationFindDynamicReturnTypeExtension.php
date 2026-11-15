<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Type;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\Query\SelectQuery;
use Crustum\Mongo\PHPStan\Traits\CollectionReferenceTrait;
use Crustum\Mongo\PHPStan\Traits\DocumentClassFromCollectionClassTrait;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Narrows the return type of `Association::find()` to
 * `SelectQuery<TargetDocument>`.
 *
 * Core declares `Association::find()` without propagating the target
 * collection's document template parameter, so chains such as
 * `$this->Articles->Authors->find()->first()` resolve to
 * `EntityInterface|null` instead of `Author|null`. This extension reads the
 * association's target collection type, and once
 * `CollectionAssociationTypeNodeResolverExtension` has converted the
 * intersection `BelongsTo&AuthorsCollection` into the generic
 * `BelongsTo<AuthorsCollection>` derives the document class via the ODM
 * naming convention, and replaces the return type with
 * `SelectQuery<AuthorDocument>`.
 */
class AssociationFindDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    use DocumentClassFromCollectionClassTrait;
    use CollectionReferenceTrait;

    /**
     * @inheritDoc
     */
    public function getClass(): string
    {
        return Association::class;
    }

    /**
     * @inheritDoc
     */
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'find';
    }

    /**
     * @inheritDoc
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $collectionClass = $this->getReferenceClass($scope, $methodCall);
        if ($collectionClass === null) {
            return null;
        }

        $documentClass = $this->getDocumentClassByCollectionClass($collectionClass);
        if ($documentClass === null || !class_exists($documentClass)) {
            return null;
        }

        return new GenericObjectType(SelectQuery::class, [new ObjectType($documentClass)]);
    }
}
