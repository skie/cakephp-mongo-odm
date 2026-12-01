<?php
declare(strict_types=1);

namespace Crustum\Mongo\PHPStan\Method;

use Crustum\Mongo\ODM\Association;
use Crustum\Mongo\ODM\BaseCollection;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;
use PHPStan\Reflection\PropertiesClassReflectionExtension;
use PHPStan\Reflection\PropertyReflection;
use PHPStan\Reflection\ReflectionProvider;

class AssociationCollectionMixinClassReflectionExtension implements
    PropertiesClassReflectionExtension,
    MethodsClassReflectionExtension
{
    /**
     * @var \PHPStan\Reflection\ReflectionProvider
     */
    protected ReflectionProvider $reflectionProvider;

    /**
     * @param \PHPStan\Reflection\ReflectionProvider $reflectionProvider
     */
    public function __construct(ReflectionProvider $reflectionProvider)
    {
        $this->reflectionProvider = $reflectionProvider;
    }

    /**
     * @return \PHPStan\Reflection\ClassReflection
     */
    protected function getCollectionReflection(): ClassReflection
    {
        return $this->reflectionProvider->getClass(BaseCollection::class);
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $classReflection Class reflection
     * @param string $methodName Method name
     */
    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        // Handle Collection classes. Native methods never reach this extension:
        // ClassReflection::hasMethod() consults the native reflection first,
        // so only unresolved names get here.
        if ($classReflection->is(BaseCollection::class)) {
            // magic findBy* and findAllBy* methods - available on ALL collection classes
            if (preg_match('/^find(All)?By/', $methodName) === 1) {
                return true;
            }
        }

        if (!$classReflection->is(Association::class)) {
            return false;
        }

        if (preg_match('/^find(All)?By/', $methodName) !== 1) {
            return false;
        }

        $classReflection = $this->getAssociationTargetClassReflection($classReflection);

        return !$classReflection->hasNativeMethod($methodName);
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $classReflection Class reflection
     * @param string $methodName Method name
     */
    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        // Handle Collection classes
        if ($classReflection->is(BaseCollection::class)) {
            // magic findBy* and findAllBy* methods
            if (preg_match('/^find(All)?By/', $methodName) === 1) {
                return new CollectionFindByPropertyMethodReflection($methodName, $classReflection);
            }
        }

        // For associations, handle magic find(All)?By methods.
        // Reached only when hasMethod() returned true, which for
        // non-collections implies a find(All)?By name.
        return new CollectionFindByPropertyMethodReflection($methodName, $this->getCollectionReflection());
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $classReflection Class reflection
     * @param string $propertyName Method name
     */
    public function hasProperty(ClassReflection $classReflection, string $propertyName): bool
    {
        if (!$classReflection->is(Association::class)) {
            return false;
        }

        return $this->getCollectionReflection()->hasInstanceProperty($propertyName);
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $classReflection Class reflection
     * @param string $propertyName Method name
     */
    public function getProperty(ClassReflection $classReflection, string $propertyName): PropertyReflection
    {
        return $this->getCollectionReflection()->getNativeProperty($propertyName);
    }

    /**
     * @param \PHPStan\Reflection\ClassReflection $classReflection
     */
    protected function getAssociationTargetClassReflection(ClassReflection $classReflection): ClassReflection
    {
        $subType = $classReflection->getActiveTemplateTypeMap()->getTypes()['T'] ?? null;
        if ($subType === null || !$subType->isObject()->yes()) {
            return $this->getCollectionReflection();
        }

        $collectionClass = $subType->getObjectClassReflections()[0] ?? null;
        if ($collectionClass !== null) {
            return $collectionClass;
        }

        return $this->getCollectionReflection();
    }
}
