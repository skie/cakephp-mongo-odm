<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\Database\ValueBinder;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\MongoExpressionInterface;
use Crustum\Mongo\Database\Expression\TextExpression;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the TextExpression class.
 */
#[CoversClass(TextExpression::class)]
class TextExpressionTest extends TestCase
{
    /**
     * Test a plain `$text` search.
     *
     * @return void
     */
    public function testPlainSearch(): void
    {
        $expression = new TextExpression('cakephp');

        $this->assertSame(['$text' => ['$search' => 'cakephp']], $expression->getConditions());
    }

    /**
     * Test known options are passed through with a `$` prefix.
     *
     * @return void
     */
    public function testKnownOptions(): void
    {
        $expression = new TextExpression('cakephp', [
            'language' => 'english',
            'caseSensitive' => true,
            'diacriticSensitive' => false,
        ]);

        $this->assertSame([
            '$text' => [
                '$search' => 'cakephp',
                '$language' => 'english',
                '$caseSensitive' => true,
                '$diacriticSensitive' => false,
            ],
        ], $expression->getConditions());
    }

    /**
     * Test unknown options are ignored.
     *
     * @return void
     */
    public function testUnknownOptionsIgnored(): void
    {
        $expression = new TextExpression('cakephp', ['limit' => 10]);

        $this->assertSame(['$text' => ['$search' => 'cakephp']], $expression->getConditions());
    }

    /**
     * Test sql() returns the JSON-encoded conditions.
     *
     * @return void
     */
    public function testSql(): void
    {
        $expression = new TextExpression('cakephp');

        $this->assertSame('{"$text":{"$search":"cakephp"}}', $expression->sql(new ValueBinder()));
    }

    /**
     * Test the expression implements the Mongo interface.
     *
     * @return void
     */
    public function testInterface(): void
    {
        $this->assertInstanceOf(MongoExpressionInterface::class, new TextExpression('cakephp'));
    }

    /**
     * Test traverse visits the expression.
     *
     * @return void
     */
    public function testTraverse(): void
    {
        $expression = new TextExpression('cakephp');

        $visited = [];
        $expression->traverse(function ($node) use (&$visited): void {
            $visited[] = $node;
        });

        $this->assertCount(1, $visited);
        $this->assertInstanceOf(TextExpression::class, $visited[0]);
    }
}
