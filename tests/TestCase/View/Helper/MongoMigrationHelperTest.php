<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\View\Helper;

use Bake\View\BakeView;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\View\Helper\MongoMigrationHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the Mongo migration bake helper.
 */
#[CoversClass(MongoMigrationHelper::class)]
class MongoMigrationHelperTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\View\Helper\MongoMigrationHelper
     */
    protected MongoMigrationHelper $helper;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->helper = new MongoMigrationHelper(new BakeView(new ServerRequest(), new Response()));
    }

    /**
     * @return void
     */
    public function testCollectionMethod(): void
    {
        $this->assertSame('drop', $this->helper->collectionMethod('drop_table'));
        $this->assertSame('create', $this->helper->collectionMethod('create_table'));
        $this->assertSame('update', $this->helper->collectionMethod(null));
        $this->assertSame('update', $this->helper->collectionMethod('other'));
    }

    /**
     * @return void
     */
    public function testIndexMethod(): void
    {
        $this->assertSame('removeIndex', $this->helper->indexMethod('drop_field'));
        $this->assertSame('addIndex', $this->helper->indexMethod(null));
        $this->assertSame('addIndex', $this->helper->indexMethod('other'));
    }

    /**
     * @return void
     */
    public function testColumnMethod(): void
    {
        $this->assertSame('removeField', $this->helper->columnMethod('drop_field'));
        $this->assertSame('addColumn', $this->helper->columnMethod(null));
        $this->assertSame('addColumn', $this->helper->columnMethod('other'));
    }

    /**
     * @return void
     */
    public function testFieldOptions(): void
    {
        $this->assertSame([], $this->helper->fieldOptions([]));
        $this->assertSame(['null' => true], $this->helper->fieldOptions(['null' => true]));
        $this->assertSame(['default' => null], $this->helper->fieldOptions(['default' => null]));
        $this->assertSame(
            ['default' => 'x', 'length' => 10, 'precision' => 2, 'scale' => 1],
            $this->helper->fieldOptions([
                'scale' => 1,
                'precision' => 2,
                'length' => 10,
                'default' => 'x',
            ]),
        );
    }

    /**
     * @param mixed $value
     * @param string|float|int|bool|null $expected
     * @param bool $numbersAsString
     * @return void
     */
    #[DataProvider('valueProvider')]
    public function testValue(mixed $value, string|float|int|bool|null $expected, bool $numbersAsString = false): void
    {
        $this->assertSame($expected, $this->helper->value($value, $numbersAsString));
    }

    /**
     * @return array<string, array{0: mixed, 1: string|float|int|bool|null, 2?: bool}>
     */
    public static function valueProvider(): array
    {
        return [
            'null' => [null, 'null'],
            'null string' => ['null', 'null'],
            'null upper' => ['NULL', 'null'],
            'true string' => ['true', 'true'],
            'false string' => ['false', 'false'],
            'bool true' => [true, 'true'],
            'bool false' => [false, 'false'],
            'int' => [42, 42],
            'float' => [1.5, 1.5],
            'int string' => ['42', 42],
            'float string' => ['1.5', 1.5],
            'int string as string' => ['42', "'42'", true],
            'plain string' => ['title', "'title'"],
            'quoted string' => ["o'clock", "'o\\'clock'"],
        ];
    }

    /**
     * @return void
     */
    public function testStringifyEmptyList(): void
    {
        $this->assertSame('', $this->helper->stringifyList([]));
        $this->assertSame('', $this->helper->stringifyList([], [], ['a' => 1]));
    }

    /**
     * @return void
     */
    public function testStringifyFlatListWithoutIndent(): void
    {
        $result = $this->helper->stringifyList(['a' => 1], ['indent' => 0]);

        $this->assertSame("'a' => 1,", $result);
    }

    /**
     * @return void
     */
    public function testStringifyListIsSortedAndIndented(): void
    {
        $result = $this->helper->stringifyList(['b' => 1, 'a' => 2]);

        $this->assertStringStartsWith("\n", $result);
        $this->assertStringEndsWith("\n    ", $result);
        $this->assertLessThan(
            strpos($result, "'b' => 1"),
            strpos($result, "'a' => 2"),
            'Keys are sorted alphabetically',
        );
    }

    /**
     * @return void
     */
    public function testStringifyListFiltersWantedOptions(): void
    {
        $result = $this->helper->stringifyList(
            ['a' => 1, 'b' => 2],
            ['indent' => 0],
            ['b' => true],
        );

        $this->assertSame("'b' => 2,", $result);
    }

    /**
     * @return void
     */
    public function testStringifyNestedList(): void
    {
        $result = $this->helper->stringifyList(['a' => ['b' => 1]], ['indent' => 0]);

        $this->assertSame("'a' => [\n    'b' => 1,\n],", $result);
    }

    /**
     * @return void
     */
    public function testStringifyNumericKeys(): void
    {
        $result = $this->helper->stringifyList([1, 2], ['indent' => 0]);

        $this->assertSame('1, 2,', $result);
    }

    /**
     * @return void
     */
    public function testStringifyDefaultForcesStringNumbers(): void
    {
        $result = $this->helper->stringifyList(['default' => 42], ['indent' => 0]);

        $this->assertSame("'default' => '42',", $result);
    }
}
