<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Type;

use Cake\Datasource\EntityInterface;
use Crustum\Mongo\PHPStan\Traits\BaseMongoRegistryReturnTrait;
use Crustum\Mongo\PHPStan\Utility\MongoNameRegistry;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * Propagates the first-argument document type through
 * `patchDocument/save/saveOrFail/saveMany*` (and the `patchEntity*` compat
 * aliases): the return type is the input document type.
 */
class CollectionFirstArgIsTheReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    use BaseMongoRegistryReturnTrait;

    /**
     * @var array<string>
     */
    private array $methodNames = [
        'patchDocument',
        'patchDocuments',
        'save',
        'saveOrFail',
        'saveMany',
        'saveManyOrFail',
        'deleteMany',
        'deleteManyOrFail',
        'patchEntity',
        'patchEntities',
    ];

    /**
     * @var class-string
     */
    protected string $className;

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
        $args = $methodCall->getArgs();
        if (count($args) === 0) {
            return null;
        }

        $type = $scope->getType($args[0]->value);

        $name = $methodReflection->getName();
        if (in_array($name, ['save', 'saveMany', 'deleteMany'], true)) {
            if ($type instanceof UnionType) {
                $types = $type->getTypes();
                $types[] = new ConstantBooleanType(false);
            } else {
                $types = [$type, new ConstantBooleanType(false)];
            }

            return new UnionType($types);
        }

        if (in_array($name, ['patchDocuments', 'patchEntities'], true)) {
            if (!$type->isIterable()->yes()) {
                return null;
            }

            $valueType = $type->getIterableValueType();
            if ($valueType->isObject()->yes()) {
                return new ArrayType(new IntegerType(), $valueType);
            }

            return null;
        }

        return $type;
    }
}
