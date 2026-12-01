<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Type;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\ODM\BaseCollection;
use Crustum\Mongo\ODM\Locator\CollectionLocator;
use Crustum\Mongo\PHPStan\Type\CollectionFirstArgIsTheReturnTypeExtension;
use Crustum\Mongo\PHPStan\Type\CollectionLocatorDynamicReturnTypeExtension;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\Int_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use TestApp\Model\Document\Article;

/**
 * Edge branches of the dynamic return type extensions that cannot be reached
 * through level-8-clean analysed fixtures (non-constant arguments, empty
 * argument lists, non-iterable subjects).
 */
class ExtensionEdgeCasesTest extends TestCase
{
    /**
     * Method without arguments resolves to null.
     *
     * @return void
     */
    public function testFirstArgNoArguments(): void
    {
        $extension = new CollectionFirstArgIsTheReturnTypeExtension(BaseCollection::class);
        $call = new MethodCall(new Variable('articles'), 'save');

        $this->assertNull($extension->getTypeFromMethodCall(
            $this->methodNamed('save'),
            $call,
            $this->scopeReturning(new ObjectType(Article::class)),
        ));
    }

    /**
     * Non-string constant argument resolves to null.
     *
     * @return void
     */
    public function testLocatorNonStringValue(): void
    {
        $extension = new CollectionLocatorDynamicReturnTypeExtension(CollectionLocator::class, 'get');
        $call = new MethodCall(new Variable('locator'), 'get', [new Arg(new Int_(1))]);

        $this->assertNull($extension->getTypeFromMethodCall(
            $this->methodNamed('get'),
            $call,
            $this->scopeReturning(new ConstantIntegerType(1)),
        ));
    }

    /**
     * No-argument call without object context resolves to null.
     *
     * @return void
     */
    public function testLocatorNoArgumentsWithoutObject(): void
    {
        $extension = new CollectionLocatorDynamicReturnTypeExtension(CollectionLocator::class, 'get');
        $call = new MethodCall(new Variable('locator'), 'get');

        $type = $this->createStub(Type::class);
        $type->method('getObjectClassReflections')->willReturn([]);

        $this->assertNull($extension->getTypeFromMethodCall(
            $this->methodNamed('get'),
            $call,
            $this->scopeReturning($type),
        ));
    }

    /**
     * Non-iterable subject for a plural method resolves to null.
     *
     * @return void
     */
    public function testPatchDocumentsNonIterable(): void
    {
        $extension = new CollectionFirstArgIsTheReturnTypeExtension(BaseCollection::class);
        $call = new MethodCall(new Variable('articles'), 'patchDocuments', [new Arg(new Variable('docs'))]);

        $this->assertNull($extension->getTypeFromMethodCall(
            $this->methodNamed('patchDocuments'),
            $call,
            // StringType keeps isIterable() reflection-free outside the analyser.
            $this->scopeReturning(new StringType()),
        ));
    }

    /**
     * Iterable of non-objects for a plural method resolves to null.
     *
     * @return void
     */
    public function testPatchEntitiesIterableOfNonObjects(): void
    {
        $extension = new CollectionFirstArgIsTheReturnTypeExtension(BaseCollection::class);
        $call = new MethodCall(new Variable('articles'), 'patchEntities', [new Arg(new Variable('docs'))]);

        $this->assertNull($extension->getTypeFromMethodCall(
            $this->methodNamed('patchEntities'),
            $call,
            $this->scopeReturning(new ArrayType(new IntegerType(), new StringType())),
        ));
    }

    /**
     * Iterable of objects for a plural alias resolves to a document list.
     *
     * @return void
     */
    public function testPatchEntitiesIterableOfObjects(): void
    {
        $extension = new CollectionFirstArgIsTheReturnTypeExtension(BaseCollection::class);
        $call = new MethodCall(new Variable('articles'), 'patchEntities', [new Arg(new Variable('docs'))]);

        $result = $extension->getTypeFromMethodCall(
            $this->methodNamed('patchEntities'),
            $call,
            $this->scopeReturning(new ArrayType(new IntegerType(), new ObjectType(Article::class))),
        );

        $this->assertSame(
            'array<int, TestApp\Model\Document\Article>',
            $result?->describe(VerbosityLevel::precise()),
        );
    }

    /**
     * @param \PHPStan\Type\Type $type The type the scope returns.
     * @return \PHPStan\Analyser\Scope
     */
    private function scopeReturning(Type $type): Scope
    {
        $scope = $this->createStub(Scope::class);
        $scope->method('getType')->willReturnCallback(static fn(): Type => $type);

        return $scope;
    }

    /**
     * @param string $name The method name.
     * @return \PHPStan\Reflection\MethodReflection
     */
    private function methodNamed(string $name): MethodReflection
    {
        $method = $this->createStub(MethodReflection::class);
        $method->method('getName')->willReturn($name);

        return $method;
    }
}
