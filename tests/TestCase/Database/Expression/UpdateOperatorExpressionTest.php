<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\UpdateOperatorExpression;
use Crustum\Mongo\Database\UpdateFunctionsBuilder;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the UpdateOperatorExpression and UpdateFunctionsBuilder classes.
 */
#[CoversClass(UpdateOperatorExpression::class)]
#[CoversClass(UpdateFunctionsBuilder::class)]
class UpdateOperatorExpressionTest extends TestCase
{
    /**
     * Test the operator and amount accessors.
     *
     * @return void
     */
    public function testAccessors(): void
    {
        $expression = new UpdateOperatorExpression('$inc', 2);

        $this->assertSame('$inc', $expression->getOperator());
        $this->assertSame(2, $expression->getAmount());
        $this->assertSame(['$inc' => 2], $expression->getConditions());
    }

    /**
     * Test an operator without a `$` prefix is normalized.
     *
     * @return void
     */
    public function testOperatorNormalization(): void
    {
        $expression = new UpdateOperatorExpression('mul', 3);

        $this->assertSame('$mul', $expression->getOperator());
        $this->assertSame(['$mul' => 3], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded operator.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new UpdateOperatorExpression('$inc', 1);

        $this->assertSame('{"$inc":1}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new UpdateOperatorExpression('$inc', 1));
    }

    /**
     * Test `inc()` builds an `$inc` operator with a default delta of 1.
     *
     * @return void
     */
    public function testBuilderInc(): void
    {
        $builder = new UpdateFunctionsBuilder();

        $this->assertSame(['$inc' => 1], $builder->inc()->getConditions());
        $this->assertSame(['$inc' => 5], $builder->inc(5)->getConditions());
    }

    /**
     * Test `dec()` builds a negative `$inc` operator.
     *
     * @return void
     */
    public function testBuilderDec(): void
    {
        $builder = new UpdateFunctionsBuilder();

        $this->assertSame(['$inc' => -1], $builder->dec()->getConditions());
        $this->assertSame(['$inc' => -3], $builder->dec(3)->getConditions());
    }

    /**
     * Test `mul()` builds a `$mul` operator.
     *
     * @return void
     */
    public function testBuilderMul(): void
    {
        $builder = new UpdateFunctionsBuilder();

        $this->assertSame(['$mul' => 2], $builder->mul(2)->getConditions());
    }

    /**
     * Test `plus()` resolves to `$inc`.
     *
     * @return void
     */
    public function testBuilderPlus(): void
    {
        $builder = new UpdateFunctionsBuilder();

        $this->assertSame(['$inc' => 4], $builder->plus(4)->getConditions());
        $this->assertSame(['$inc' => 2], $builder->plus(new IdentifierExpression('count'), 2)->getConditions());
        $this->assertSame(['$inc' => 1], $builder->plus(new IdentifierExpression('count'))->getConditions());
    }
}
