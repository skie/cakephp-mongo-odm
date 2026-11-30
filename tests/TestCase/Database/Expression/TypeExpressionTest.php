<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\TypeExpression;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the TypeExpression class.
 */
#[CoversClass(TypeExpression::class)]
class TypeExpressionTest extends TestCase
{
    /**
     * Test named BSON types map to their numeric codes.
     *
     * @param string $name The BSON type name.
     * @param int $code The expected numeric code.
     * @return void
     */
    #[DataProvider('typeProvider')]
    public function testNamedTypes(string $name, int $code): void
    {
        $expression = new TypeExpression('field', $name);

        $this->assertSame(['field' => ['$type' => $code]], $expression->getConditions());
    }

    /**
     * Provides every entry of the BSON type map.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    public static function typeProvider(): array
    {
        $cases = [];
        foreach (TypeExpression::BSON_TYPES as $name => $code) {
            $cases[$name] = [$name, $code];
        }

        return $cases;
    }

    /**
     * Test a numeric code passes through untouched.
     *
     * @return void
     */
    public function testNumericCode(): void
    {
        $expression = new TypeExpression('field', 2);

        $this->assertSame(['field' => ['$type' => 2]], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new TypeExpression('field', 'string');

        $this->assertSame('{"field":{"$type":2}}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new TypeExpression('field', 'string'));
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new TypeExpression('field', 'string');

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertInstanceOf(TypeExpression::class, $visited[0]);
    }
}
