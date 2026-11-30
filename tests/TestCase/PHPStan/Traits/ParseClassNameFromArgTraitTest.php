<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\PHPStan\Traits;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\PHPStan\Rule\Traits\ParseClassNameFromArgTrait;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;

/**
 * Tests the ParseClassNameFromArgTrait.
 */
class ParseClassNameFromArgTraitTest extends TestCase
{
    /**
     * @var object
     */
    private object $subject;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new class {
            use ParseClassNameFromArgTrait;

            /**
             * @param \PhpParser\Node\Expr $value
             * @return string|null
             */
            public function resolve($value): ?string
            {
                return $this->parseClassNameFromExprTrait($value);
            }
        };
    }

    /**
     * Test string literals resolve to their value.
     *
     * @return void
     */
    public function testStringLiteral(): void
    {
        $this->assertSame('App\\User', $this->subject->resolve(new String_('App\\User')));
    }

    /**
     * Test `::class` fetches resolve to the class name.
     *
     * @return void
     */
    public function testClassConstFetch(): void
    {
        $node = new ClassConstFetch(new Name('App\\User'), 'class');

        $this->assertSame('App\\User', $this->subject->resolve($node));
    }

    /**
     * Test other expressions resolve to null.
     *
     * @return void
     */
    public function testOtherExpression(): void
    {
        $this->assertNull($this->subject->resolve(new Variable('user')));
    }
}
