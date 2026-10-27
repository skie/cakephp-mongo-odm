<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Type;

use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\PHPStan\Traits\BaseMongoRegistryReturnTrait;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use ReflectionException;

/**
 * Resolves `CollectionLocator::get('Articles')` and
 * `LocatorAwareTrait::fetchCollection('Articles')` to the concrete
 * `*Collection` class.
 */
class CollectionLocatorDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    use BaseMongoRegistryReturnTrait {
        getTypeFromMethodCall as getTypeFromMethodCallWithArgs;
    }

    /**
     * @var class-string
     */
    protected string $className;

    /**
     * @var string
     */
    protected string $methodName;
    protected string $defaultClass;
    protected string $namespaceFormat;

    private readonly MongoNameRegistry $mongoNameRegistry;

    /**
     * @param class-string $className The target className.
     * @param string $methodName The dynamic method to handle.
     */
    public function __construct(string $className, string $methodName, ?MongoNameRegistry $mongoNameRegistry = null)
    {
        $this->className = $className;
        $this->methodName = $methodName;
        $this->defaultClass = BaseCollection::class;
        $this->namespaceFormat = '%s\\Model\\Collection\\%sCollection';
        $this->mongoNameRegistry = $mongoNameRegistry ?? MongoNameRegistry::instance();
    }

    /**
     * @throws \PHPStan\ShouldNotHappenException
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        if (count($methodCall->getArgs()) === 0) {
            $targetClassReflection = $this->getTargetClassReflection($scope, $methodCall);
            $type = null;
            if ($targetClassReflection !== null) {
                $type = $this->getReturnTypeWithoutArgs($methodReflection, $methodCall, $targetClassReflection);
            }
            if ($type !== null) {
                return $type;
            }

            return null;
        }

        return $this->getTypeFromMethodCallWithArgs($methodReflection, $methodCall, $scope);
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $target
     * @throws \ReflectionException
     */
    protected function getDefaultCollection(ClassReflection $target): ?string
    {
        $default = $target->getNativeReflection()
            ->getProperty('defaultCollection')
            ->getDefaultValueExpression();
        if ($default instanceof String_) {
            return $default->value;
        }

        return null;
    }

    /**
     * @param \PHPStan\Reflection\MethodReflection $methodReflection
     * @param \PhpParser\Node\Expr\MethodCall $methodCall
     * @param \PHPStan\Reflection\ClassReflection $targetClassReflection
     * @return \PHPStan\Type\Type|null
     */
    protected function getReturnTypeWithoutArgs(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        ClassReflection $targetClassReflection,
    ): ?Type {
        try {
            $defaultCollection = $this->getDefaultCollection($targetClassReflection);
            if (is_string($defaultCollection) && $defaultCollection !== '') {
                return $this->getMongoType($defaultCollection);
            }
        } catch (ReflectionException) {
        }

        return null;
    }

    /**
     * @param \PHPStan\Analyser\Scope $scope
     * @param \PhpParser\Node\Expr\MethodCall $methodCall
     * @return \PHPStan\Reflection\ClassReflection|null
     */
    protected function getTargetClassReflection(Scope $scope, MethodCall $methodCall): ?ClassReflection
    {
        return $scope->getType($methodCall->var)->getObjectClassReflections()[0] ?? null;
    }
}
