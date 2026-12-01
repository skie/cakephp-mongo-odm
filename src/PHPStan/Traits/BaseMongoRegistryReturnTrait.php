<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Traits;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

use function count;

/**
 * Resolves the first string argument of a registry-style call
 * (`get('Articles')`, `fetchCollection('Articles')`) to an `ObjectType`.
 *
 * Mirrors `CakeDC\PHPStan\Traits\BaseCakeRegistryReturnTrait`; self-contained
 * so this package does not depend on `cakedc/cakephp-phpstan` at runtime.
 */
trait BaseMongoRegistryReturnTrait
{
    /**
     * @throws \PHPStan\ShouldNotHappenException
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        if (count($methodCall->getArgs()) === 0) {
            return null;
        }

        $argType = $scope->getType($methodCall->getArgs()[0]->value);
        $names = $argType->getConstantStrings();
        if ($names === []) {
            return new StringType()->isSuperTypeOf($argType)->yes()
                ? new ObjectType($this->defaultClass)
                : null;
        }

        if (!TypeCombinator::union(...$names)->isSuperTypeOf($argType)->yes()) {
            return null;
        }

        return TypeCombinator::union(...array_map(
            fn($name) => $this->getMongoType($name->getValue()),
            $names,
        ));
    }

    /**
     * @inheritDoc
     */
    public function getClass(): string
    {
        return $this->className;
    }

    /**
     * @inheritDoc
     */
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === $this->methodName;
    }

    /**
     * @param string $baseName
     */
    protected function getMongoType(string $baseName): ObjectType
    {
        $className = $this->mongoNameRegistry->getClassName($baseName, $this->namespaceFormat);
        if ($className !== null) {
            return new ObjectType($className);
        }

        return new ObjectType($this->defaultClass);
    }
}
