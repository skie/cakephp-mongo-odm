<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Traits;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;
use function method_exists;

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
        if (!method_exists($argType, 'getValue')) {
            return new ObjectType($this->defaultClass);
        }
        $value = $argType->getValue();
        if (!is_string($value)) {
            return null;
        }

        return $this->getMongoType($value);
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
