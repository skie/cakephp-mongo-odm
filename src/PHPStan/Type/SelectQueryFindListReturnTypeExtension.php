<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Type;

use Crustum\Mongo\ODM\Query\SelectQuery;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * Provides proper return types for `find('list')->toArray()`:
 * `array<int|string, string>`, or `array<int|string, array<int|string, string>>`
 * when `groupField` is provided. Handles chained queries.
 */
class SelectQueryFindListReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    /**
     * @inheritDoc
     */
    public function getClass(): string
    {
        return SelectQuery::class;
    }

    /**
     * @inheritDoc
     */
    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'toArray';
    }

    /**
     * @inheritDoc
     */
    public function getTypeFromMethodCall(
        MethodReflection $methodReflection,
        MethodCall $methodCall,
        Scope $scope,
    ): ?Type {
        $findListCall = $this->findFindListCall($methodCall->var);
        if (!$findListCall instanceof MethodCall) {
            return null;
        }

        $keyType = new UnionType([new IntegerType(), new StringType()]);
        $valueType = new StringType();

        if ($this->hasGroupField($findListCall)) {
            return new ArrayType(
                $keyType,
                new ArrayType($keyType, $valueType),
            );
        }

        return new ArrayType($keyType, $valueType);
    }

    /**
     * Recursively find the find('list') call in the method call chain.
     */
    private function findFindListCall(mixed $expr): ?MethodCall
    {
        if (!$expr instanceof MethodCall) {
            return null;
        }

        if ($this->isFindListCall($expr)) {
            return $expr;
        }

        return $this->findFindListCall($expr->var);
    }

    /**
     * Check if a method call is find('list').
     */
    private function isFindListCall(MethodCall $methodCall): bool
    {
        if (!$methodCall->name instanceof Identifier) {
            return false;
        }

        if ($methodCall->name->name !== 'find') {
            return false;
        }

        $args = $methodCall->getArgs();
        if (count($args) === 0) {
            return false;
        }

        $firstArg = $args[0]->value;
        if (!$firstArg instanceof String_) {
            return false;
        }

        return $firstArg->value === 'list';
    }

    /**
     * Check if the find('list') call has a groupField argument.
     */
    private function hasGroupField(MethodCall $methodCall): bool
    {
        $args = $methodCall->getArgs();

        foreach ($args as $arg) {
            // Check for named argument: groupField: 'something'
            if ($arg->name instanceof Identifier && $arg->name->name === 'groupField') {
                return true;
            }
        }

        return false;
    }
}
