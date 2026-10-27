<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Expression;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Expression\FunctionExpression;
use Crustum\Mongo\Database\Expression\IdentifierExpression;
use Crustum\Mongo\Database\FunctionsBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the FunctionsBuilder (Cake-style aggregation functions factory).
 */
#[CoversClass(FunctionsBuilder::class)]
class FunctionsBuilderTest extends TestCase
{
    /**
     * The functions builder.
     *
     * @var \Crustum\Mongo\Database\FunctionsBuilder
     */
    protected FunctionsBuilder $functions;

    /**
     * Set up before each test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->functions = new FunctionsBuilder();
    }

    /**
     * Test the accumulator aggregates.
     *
     * @return void
     */
    public function testAggregates(): void
    {
        $this->assertSame(['$sum' => '$qty'], $this->functions->sum('$qty')->getConditions());
        $this->assertSame(['$avg' => '$qty'], $this->functions->avg('$qty')->getConditions());
        $this->assertSame(['$max' => '$qty'], $this->functions->max('$qty')->getConditions());
        $this->assertSame(['$min' => '$qty'], $this->functions->min('$qty')->getConditions());
    }

    /**
     * Test count renders an empty operator document.
     *
     * @return void
     */
    public function testCount(): void
    {
        $this->assertEquals(['$count' => (object)[]], $this->functions->count()->getConditions());
    }

    /**
     * Test countField builds a grouped COUNT(column) via $sum/$cond/$ifNull.
     *
     * @return void
     */
    public function testCountField(): void
    {
        $this->assertSame(
            [
                '$sum' => [
                    '$cond' => [
                        ['$ne' => [['$ifNull' => ['$articles._id', null]], null]],
                        1,
                        0,
                    ],
                ],
            ],
            $this->functions->countField('articles._id')->getConditions(),
        );
    }

    /**
     * Test rand and rowNumber render empty operator documents.
     *
     * @return void
     */
    public function testEmptyDocumentOperators(): void
    {
        $this->assertEquals(['$rand' => (object)[]], $this->functions->rand()->getConditions());
        $this->assertEquals(['$documentNumber' => (object)[]], $this->functions->rowNumber()->getConditions());
    }

    /**
     * Test concat and coalesce build array operators.
     *
     * @return void
     */
    public function testConcatAndCoalesce(): void
    {
        $this->assertSame(
            ['$concat' => ['$first', '$last']],
            $this->functions->concat(['$first', '$last'])->getConditions(),
        );
        $this->assertSame(
            ['$ifNull' => ['$nickname', '$username']],
            $this->functions->coalesce(['$nickname', '$username'])->getConditions(),
        );
    }

    /**
     * Test concatStrings coerces non-string scalars via $toString.
     *
     * @return void
     */
    public function testConcatStrings(): void
    {
        $this->assertSame(
            ['$concat' => ['$first', ' string', ['$toString' => 1]]],
            $this->functions->concatStrings(['$first', ' string', 1])->getConditions(),
        );
        $this->assertSame(
            ['$concat' => [['$toString' => 1.5], ['$toString' => true], '$last']],
            $this->functions->concatStrings([1.5, true, '$last'])->getConditions(),
        );
    }

    /**
     * Test cast builds a $convert operator.
     *
     * @return void
     */
    public function testCast(): void
    {
        $this->assertSame(
            ['$convert' => ['input' => '$age', 'to' => 'int']],
            $this->functions->cast('$age', 'int')->getConditions(),
        );
    }

    /**
     * Test date-related operators.
     *
     * @return void
     */
    public function testDateOperators(): void
    {
        $this->assertSame(
            ['$dateDiff' => ['startDate' => '$a', 'endDate' => '$b', 'unit' => 'day']],
            $this->functions->dateDiff('$a', '$b', 'day')->getConditions(),
        );
        $this->assertSame(
            ['$dateDiff' => ['startDate' => '$a', 'endDate' => '$b', 'unit' => 'day', 'timezone' => 'Europe/Moscow']],
            $this->functions->dateDiff('$a', '$b', 'day', 'Europe/Moscow')->getConditions(),
        );
        $this->assertSame(
            ['$dateAdd' => ['startDate' => '$installed', 'unit' => 'day', 'amount' => 30]],
            $this->functions->dateAdd('$installed', 'day', 30)->getConditions(),
        );
        $this->assertSame(
            ['$year' => ['date' => '$created']],
            $this->functions->extract('year', '$created')->getConditions(),
        );
        $this->assertSame(
            ['$year' => ['date' => '$created']],
            $this->functions->extract('year', new IdentifierExpression('created'))->getConditions(),
        );
        $this->assertSame(
            ['$dayOfWeek' => ['date' => '$created']],
            $this->functions->dayOfWeek('$created')->getConditions(),
        );
        $this->assertSame(
            ['$dayOfWeek' => ['date' => '$created']],
            $this->functions->weekday('$created')->getConditions(),
        );
        $this->assertSame(
            ['$year' => ['date' => '$created']],
            $this->functions->datePart('year', '$created')->getConditions(),
        );
    }

    /**
     * Test now() returns the current date system variable.
     *
     * @return void
     */
    public function testNow(): void
    {
        $this->assertSame('$$NOW', $this->functions->now());
    }

    /**
     * Test lag/lead map to a window $shift.
     *
     * @return void
     */
    public function testLagLead(): void
    {
        $this->assertSame(
            ['$shift' => ['output' => '$amount', 'by' => 2, 'default' => 0]],
            $this->functions->lag('$amount', 2, 0)->getConditions(),
        );
        $this->assertSame(
            ['$shift' => ['output' => '$amount', 'by' => -2]],
            $this->functions->lead('$amount', 2)->getConditions(),
        );
    }

    /**
     * Test the public $shift primitive follows the server sign convention.
     *
     * @return void
     */
    public function testShift(): void
    {
        $this->assertSame(
            ['$shift' => ['output' => '$amount', 'by' => -1]],
            $this->functions->shift('$amount', -1)->getConditions(),
        );
        $this->assertSame(
            ['$shift' => ['output' => '$amount', 'by' => 1, 'default' => 0]],
            $this->functions->shift('$amount', 1, 0)->getConditions(),
        );
    }

    /**
     * Test rank/denseRank/documentNumber render empty operator documents.
     *
     * @return void
     */
    public function testWindowRankOperators(): void
    {
        $this->assertEquals(['$rank' => (object)[]], $this->functions->rank()->getConditions());
        $this->assertEquals(['$denseRank' => (object)[]], $this->functions->denseRank()->getConditions());
        $this->assertEquals(
            ['$documentNumber' => (object)[]],
            $this->functions->documentNumber()->getConditions(),
        );
        $this->assertEquals(
            ['$documentNumber' => (object)[]],
            $this->functions->rowNumber()->getConditions(),
        );
    }

    /**
     * Test derivative/integral render input with an optional unit.
     *
     * @return void
     */
    public function testDerivativeIntegral(): void
    {
        $this->assertSame(
            ['$derivative' => ['input' => '$x']],
            $this->functions->derivative('$x')->getConditions(),
        );
        $this->assertSame(
            ['$derivative' => ['input' => '$x', 'unit' => 'hour']],
            $this->functions->derivative('$x', 'hour')->getConditions(),
        );
        $this->assertSame(
            ['$integral' => ['input' => '$x', 'unit' => 'day']],
            $this->functions->integral('$x', 'day')->getConditions(),
        );
    }

    /**
     * Test expMovingAvg renders periods (N) or alpha weighting.
     *
     * @return void
     */
    public function testExpMovingAvg(): void
    {
        $this->assertSame(
            ['$expMovingAvg' => ['input' => '$x', 'N' => 3]],
            $this->functions->expMovingAvg('$x', ['periods' => 3])->getConditions(),
        );
        $this->assertSame(
            ['$expMovingAvg' => ['input' => '$x', 'alpha' => 0.75]],
            $this->functions->expMovingAvg('$x', ['alpha' => 0.75])->getConditions(),
        );
    }

    /**
     * Test expMovingAvg rejects a weighting without periods or alpha.
     *
     * @return void
     */
    public function testExpMovingAvgRejectsEmptyWeighting(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->functions->expMovingAvg('$x', []);
    }

    /**
     * Test linearFill/locf render the fill expression.
     *
     * @return void
     */
    public function testLinearFillLocf(): void
    {
        $this->assertSame(
            ['$linearFill' => '$x'],
            $this->functions->linearFill('$x')->getConditions(),
        );
        $this->assertSame(
            ['$locf' => '$x'],
            $this->functions->locf('$x')->getConditions(),
        );
    }

    /**
     * Test jsonValue renders the bare $getField shorthand without input.
     *
     * @return void
     */
    public function testJsonValue(): void
    {
        $this->assertSame(
            ['$getField' => ['field' => 'meta', 'input' => '$doc']],
            $this->functions->jsonValue('meta', '$doc')->getConditions(),
        );
        $this->assertSame(
            ['$getField' => 'meta'],
            $this->functions->jsonValue('meta')->getConditions(),
        );
    }

    /**
     * Test aggregate and __call build an arbitrary operator.
     *
     * `toUpper()`/`toLower()`/`binarySize()` are explicit methods now; `__call`
     * covers the remaining operators without a dedicated method.
     *
     * @return void
     */
    public function testAggregateAndMagicCall(): void
    {
        $this->assertInstanceOf(FunctionExpression::class, $this->functions->aggregate('$toLower', ['$name']));
        $this->assertSame(
            ['$toLower' => '$name'],
            $this->functions->aggregate('toLower', ['$name'])->getConditions(),
        );

        // Explicit methods resolve directly (not through __call).
        $this->assertTrue(method_exists($this->functions, 'toUpper'));
        $this->assertTrue(method_exists($this->functions, 'toLower'));
        $this->assertTrue(method_exists($this->functions, 'binarySize'));
        $this->assertSame(
            ['$toUpper' => '$title'],
            $this->functions->toUpper('$title')->getConditions(),
        );
        $this->assertSame(
            ['$toLower' => '$name'],
            $this->functions->toLower('$name')->getConditions(),
        );
        $this->assertSame(
            ['$binarySize' => '$data'],
            $this->functions->binarySize('$data')->getConditions(),
        );

        // __call — no myCustomOp() method on FunctionsBuilder.
        $this->assertFalse(method_exists($this->functions, 'myCustomOp'));
        $this->assertSame(
            ['$myCustomOp' => '$field'],
            $this->functions->myCustomOp('$field')->getConditions(),
        );
    }

    /**
     * Test filter() builds a $filter array-filter operator.
     *
     * The `cond` accepts an `$expr`-style condition (e.g. `eq`), which renders
     * as an operator document — no raw arrays required on the caller side.
     *
     * @return void
     */
    public function testFilter(): void
    {
        $func = $this->functions;
        $cond = $func->and([$func->eq('$$item.highlighted', true)]);

        $this->assertSame(
            ['$filter' => [
                'input' => '$_join_tags',
                'as' => 'item',
                'cond' => ['$and' => [['$eq' => ['$$item.highlighted', true]]]],
            ]],
            $func->filter('$_join_tags', 'item', $cond)->getConditions(),
        );
    }

    /**
     * Test map() builds a $map array-projection operator.
     *
     * @return void
     */
    public function testMap(): void
    {
        $func = $this->functions;
        $projection = [
            'id' => '$$item.id',
            'name' => '$$item.name',
        ];

        $this->assertSame(
            ['$map' => [
                'input' => '$tags',
                'as' => 'item',
                'in' => $projection,
            ]],
            $func->map('$tags', 'item', $projection)->getConditions(),
        );
    }

    /**
     * Test sortArray() builds a $sortArray in-document sort operator.
     *
     * @return void
     */
    public function testSortArray(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$sortArray' => [
                'input' => '$tags',
                'sortBy' => ['name' => 1],
            ]],
            $func->sortArray('$tags', ['name' => 1])->getConditions(),
        );
    }

    /**
     * Test comparison/conjunction operators render $expr-style documents.
     *
     * These are used as `$filter` conditions over in-document arrays (junction
     * through-rows), so they must render operator documents, not `{field: value}`
     * query documents.
     *
     * @return void
     */
    public function testComparisonAndConjunctionOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$eq' => ['$$item.highlighted', true]],
            $func->eq('$$item.highlighted', true)->getConditions(),
        );
        $this->assertSame(
            ['$and' => [
                ['$eq' => ['$$item.a', 1]],
                ['$eq' => ['$$item.b', 2]],
            ]],
            $func->and([
                $func->eq('$$item.a', 1),
                $func->eq('$$item.b', 2),
            ])->getConditions(),
        );
        $this->assertSame(
            ['$or' => [
                ['$eq' => ['$$item.a', 1]],
                ['$eq' => ['$$item.a', 2]],
            ]],
            $func->or([
                $func->eq('$$item.a', 1),
                $func->eq('$$item.a', 2),
            ])->getConditions(),
        );
        $this->assertSame(
            ['$nor' => [
                ['$eq' => ['$$item.a', 1]],
            ]],
            $func->nor([$func->eq('$$item.a', 1)])->getConditions(),
        );
        $this->assertSame(
            ['$gt' => ['$$item.age', 18]],
            $func->gt('$$item.age', 18)->getConditions(),
        );
        $this->assertSame(
            ['$gte' => ['$$item.age', 18]],
            $func->gte('$$item.age', 18)->getConditions(),
        );
        $this->assertSame(
            ['$lt' => ['$$item.age', 18]],
            $func->lt('$$item.age', 18)->getConditions(),
        );
        $this->assertSame(
            ['$lte' => ['$$item.age', 18]],
            $func->lte('$$item.age', 18)->getConditions(),
        );
        $this->assertSame(
            ['$not' => ['$eq' => ['$$item.a', 1]]],
            $func->not($func->eq('$$item.a', 1))->getConditions(),
        );
        $this->assertSame(
            ['$regexMatch' => ['input' => '$$item.name', 'regex' => '^tag.*$']],
            $func->regexMatch('$$item.name', '^tag.*$')->getConditions(),
        );
        $this->assertSame(
            ['$expr' => ['$eq' => [1, 0]]],
            $func->expr($func->eq(1, 0))->getConditions(),
        );
    }

    /**
     * Test type/inArray/isMissingOrNull and condWhenPresent for optional unwind paths.
     *
     * @return void
     */
    public function testTypeAndCondWhenPresent(): void
    {
        $func = $this->functions;

        $this->assertSame(['$type' => '$author'], $func->type('$author')->getConditions());
        $this->assertSame(['$type' => '$author'], $func->type('author')->getConditions());
        $this->assertSame(
            ['$in' => [['$type' => '$author'], ['missing', 'null']]],
            $func->isMissingOrNull('$author')->getConditions(),
        );
        $this->assertSame(
            [
                '$cond' => [
                    ['$in' => [['$type' => '$author'], ['missing', 'null']]],
                    null,
                    ['name' => '$author.name'],
                ],
            ],
            $func->condWhenPresent('$author', ['name' => '$author.name'])->getConditions(),
        );
    }

    /**
     * Test string/conversion/math operators render their $-operator documents.
     *
     * @return void
     */
    public function testStringConversionAndMathOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$toString' => '$_id'], $func->toString('$_id')->getConditions());
        $this->assertSame(['$toInt' => '$digit'], $func->toInt('$digit')->getConditions());
        $this->assertSame(
            ['$substrCP' => ['$name', 0, 3]],
            $func->substr('$name', 0, 3)->getConditions(),
        );
        $this->assertSame(['$strLenCP' => '$name'], $func->strLenCP('$name')->getConditions());
        $this->assertSame(['$subtract' => ['$a', '$b']], $func->subtract('$a', '$b')->getConditions());
        $this->assertSame(
            ['$add' => ['$a', '$b', 1]],
            $func->add('$a', '$b', 1)->getConditions(),
        );
        $this->assertSame(
            ['$multiply' => ['$price', '$qty']],
            $func->multiply('$price', '$qty')->getConditions(),
        );
        $this->assertSame(['$mod' => ['$n', 2]], $func->mod('$n', 2)->getConditions());
    }

    /**
     * Test nested operator composition resolves recursively.
     *
     * Models the SQL `id % 2` parity rewrite: the last hex digit of `_id`
     * (string -> length -> last char -> int -> mod) must render as nested
     * `$`-operator documents with no raw arrays on the caller side.
     *
     * @return void
     */
    public function testNestedOperatorComposition(): void
    {
        $func = $this->functions;
        $str = $func->toString('$_id');
        $lastIndex = $func->subtract($func->strLenCP($str), 1);
        $lastChar = $func->toInt($func->substr($str, $lastIndex, 1));
        $odd = $func->mod($lastChar, 2);

        $this->assertSame(
            ['$mod' => [
                ['$toInt' => [
                    '$substrCP' => [
                        ['$toString' => '$_id'],
                        ['$subtract' => [['$strLenCP' => ['$toString' => '$_id']], 1]],
                        1,
                    ],
                ]],
                2,
            ]],
            $odd->getConditions(),
        );
    }

    /**
     * Test B1 trigonometry operators render their $-operator documents.
     *
     * @return void
     */
    public function testTrigonometryOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$sin' => '$x'], $func->sin('$x')->getConditions());
        $this->assertSame(['$sinh' => '$x'], $func->sinh('$x')->getConditions());
        $this->assertSame(['$cos' => '$x'], $func->cos('$x')->getConditions());
        $this->assertSame(['$cosh' => '$x'], $func->cosh('$x')->getConditions());
        $this->assertSame(['$tan' => '$x'], $func->tan('$x')->getConditions());
        $this->assertSame(['$tanh' => '$x'], $func->tanh('$x')->getConditions());
        $this->assertSame(['$asin' => '$x'], $func->asin('$x')->getConditions());
        $this->assertSame(['$asinh' => '$x'], $func->asinh('$x')->getConditions());
        $this->assertSame(['$acos' => '$x'], $func->acos('$x')->getConditions());
        $this->assertSame(['$acosh' => '$x'], $func->acosh('$x')->getConditions());
        $this->assertSame(['$atan' => '$x'], $func->atan('$x')->getConditions());
        $this->assertSame(['$atanh' => '$x'], $func->atanh('$x')->getConditions());
        $this->assertSame(['$atan2' => ['$y', '$x']], $func->atan2('$y', '$x')->getConditions());
        $this->assertSame(
            ['$degreesToRadians' => '$deg'],
            $func->degreesToRadians('$deg')->getConditions(),
        );
        $this->assertSame(
            ['$radiansToDegrees' => '$rad'],
            $func->radiansToDegrees('$rad')->getConditions(),
        );
    }

    /**
     * Test B2 bitwise operators render their $-operator documents.
     *
     * @return void
     */
    public function testBitwiseOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$bitAnd' => ['$a', '$b']], $func->bitAnd('$a', '$b')->getConditions());
        $this->assertSame(['$bitOr' => ['$a', '$b']], $func->bitOr('$a', '$b')->getConditions());
        $this->assertSame(['$bitXor' => ['$a', '$b']], $func->bitXor('$a', '$b')->getConditions());
        $this->assertSame(['$bitNot' => '$a'], $func->bitNot('$a')->getConditions());
    }

    /**
     * Test B3 set operators render their $-operator documents.
     *
     * @return void
     */
    public function testSetOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$setUnion' => ['$a', '$b']], $func->setUnion('$a', '$b')->getConditions());
        $this->assertSame(
            ['$setIntersection' => ['$a', '$b']],
            $func->setIntersection('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$setDifference' => ['$a', '$b']],
            $func->setDifference('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$setIsSubset' => ['$a', '$b']],
            $func->setIsSubset('$a', '$b')->getConditions(),
        );
        $this->assertSame(['$setEquals' => ['$a', '$b']], $func->setEquals('$a', '$b')->getConditions());
        $this->assertSame(['$allElementsTrue' => ['$set']], $func->allElementsTrue('$set')->getConditions());
        $this->assertSame(['$anyElementTrue' => ['$set']], $func->anyElementTrue('$set')->getConditions());
    }

    /**
     * Test B4 data-size operators render their $-operator documents.
     *
     * @return void
     */
    public function testDataSizeOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$binarySize' => '$bin'], $func->binarySize('$bin')->getConditions());
        $this->assertSame(['$bsonSize' => '$doc'], $func->bsonSize('$doc')->getConditions());
    }

    /**
     * Test B5 array operators render their $-operator documents.
     *
     * @return void
     */
    public function testArrayOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$concatArrays' => ['$a', '$b']],
            $func->concatArrays('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$arrayToObject' => '$arr'],
            $func->arrayToObject('$arr')->getConditions(),
        );
        $this->assertSame(
            ['$objectToArray' => '$doc'],
            $func->objectToArray('$doc')->getConditions(),
        );
        $this->assertSame(
            ['$indexOfArray' => ['$arr', 'x']],
            $func->indexOfArray('$arr', 'x')->getConditions(),
        );
        $this->assertSame(
            ['$slice' => ['$arr', 2]],
            $func->slice('$arr', 2)->getConditions(),
        );
        $this->assertSame(
            ['$slice' => ['$arr', 1, 2]],
            $func->slice('$arr', 2, 1)->getConditions(),
        );
        $this->assertSame(
            ['$reduce' => ['input' => '$arr', 'initialValue' => 0, 'in' => '$$value']],
            $func->reduce('$arr', 0, '$$value')->getConditions(),
        );
        $this->assertSame(
            ['$reverseArray' => '$arr'],
            $func->reverseArray('$arr')->getConditions(),
        );
        $this->assertSame(
            ['$zip' => ['inputs' => ['$a', '$b']]],
            $func->zip(['$a', '$b'])->getConditions(),
        );
        $this->assertSame(
            ['$zip' => ['inputs' => ['$a', '$b'], 'useLongestLength' => true]],
            $func->zip(['$a', '$b'], null, true)->getConditions(),
        );
        $this->assertSame(['$range' => [0, 5]], $func->range(0, 5)->getConditions());
        $this->assertSame(['$range' => [0, 10, 2]], $func->range(0, 10, 2)->getConditions());
        $this->assertSame(['$sampleRate' => 0.33], $func->sampleRate(0.33)->getConditions());
    }

    /**
     * Test B6 string operators render their $-operator documents.
     *
     * @return void
     */
    public function testStringOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$toLower' => '$name'], $func->toLower('$name')->getConditions());
        $this->assertSame(['$toUpper' => '$name'], $func->toUpper('$name')->getConditions());
        $this->assertSame(['$split' => ['$s', ',']], $func->split('$s', ',')->getConditions());
        $this->assertSame(
            ['$substrBytes' => ['$s', 0, 2]],
            $func->substrBytes('$s', 0, 2)->getConditions(),
        );
        $this->assertSame(['$strLenBytes' => '$s'], $func->strLenBytes('$s')->getConditions());
        $this->assertSame(['$trim' => ['input' => '$s']], $func->trim('$s')->getConditions());
        $this->assertSame(
            ['$trim' => ['input' => '$s', 'chars' => ' ']],
            $func->trim('$s', ' ')->getConditions(),
        );
        $this->assertSame(['$ltrim' => ['input' => '$s']], $func->ltrim('$s')->getConditions());
        $this->assertSame(['$rtrim' => ['input' => '$s']], $func->rtrim('$s')->getConditions());
        $this->assertSame(
            ['$indexOfBytes' => ['$s', 'x']],
            $func->indexOfBytes('$s', 'x')->getConditions(),
        );
        $this->assertSame(
            ['$indexOfCP' => ['$s', 'x']],
            $func->indexOfCP('$s', 'x')->getConditions(),
        );
        $this->assertSame(
            ['$regexFind' => ['input' => '$s', 'regex' => 'a+']],
            $func->regexFind('$s', 'a+')->getConditions(),
        );
        $this->assertSame(
            ['$regexFindAll' => ['input' => '$s', 'regex' => 'a+']],
            $func->regexFindAll('$s', 'a+')->getConditions(),
        );
        $this->assertSame(
            ['$replaceOne' => ['input' => '$s', 'find' => 'a', 'replacement' => 'b']],
            $func->replaceOne('$s', 'a', 'b')->getConditions(),
        );
        $this->assertSame(
            ['$replaceAll' => ['input' => '$s', 'find' => 'a', 'replacement' => 'b']],
            $func->replaceAll('$s', 'a', 'b')->getConditions(),
        );
        $this->assertSame(
            ['$strcasecmp' => ['$a', '$b']],
            $func->strCaseCmp('$a', '$b')->getConditions(),
        );
    }

    /**
     * Test B7 date operators render their $-operator documents.
     *
     * @return void
     */
    public function testDateConversionAndPartOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateToString' => ['date' => '$d']],
            $func->dateToString('$d')->getConditions(),
        );
        $this->assertSame(
            ['$dateToString' => ['date' => '$d', 'format' => '%Y']],
            $func->dateToString('$d', '%Y')->getConditions(),
        );
        $this->assertSame(
            ['$dateFromString' => ['dateString' => '$s']],
            $func->dateFromString('$s')->getConditions(),
        );
        $this->assertSame(
            ['$dateFromParts' => ['year' => 2024]],
            $func->dateFromParts(2024)->getConditions(),
        );
        $this->assertSame(
            ['$dateFromParts' => ['isoWeekYear' => 2024]],
            $func->dateFromIsoWeekParts(2024)->getConditions(),
        );
        $this->assertSame(
            ['$dateToParts' => ['date' => '$d']],
            $func->dateToParts('$d')->getConditions(),
        );
        $this->assertSame(
            ['$dateTrunc' => ['date' => '$d', 'unit' => 'day']],
            $func->dateTrunc('$d', 'day')->getConditions(),
        );
        $this->assertSame(['$isoWeek' => ['date' => '$d']], $func->isoWeek('$d')->getConditions());
        $this->assertSame(
            ['$isoWeekYear' => ['date' => '$d']],
            $func->isoWeekYear('$d')->getConditions(),
        );
        $this->assertSame(
            ['$isoDayOfWeek' => ['date' => '$d']],
            $func->isoDayOfWeek('$d')->getConditions(),
        );
        $this->assertSame(['$hour' => ['date' => '$d']], $func->hour('$d')->getConditions());
        $this->assertSame(['$minute' => ['date' => '$d']], $func->minute('$d')->getConditions());
        $this->assertSame(['$second' => ['date' => '$d']], $func->second('$d')->getConditions());
        $this->assertSame(
            ['$millisecond' => ['date' => '$d']],
            $func->millisecond('$d')->getConditions(),
        );
        $this->assertSame(['$week' => ['date' => '$d']], $func->week('$d')->getConditions());
        $this->assertSame(
            ['$dayOfMonth' => ['date' => '$d']],
            $func->dayOfMonth('$d')->getConditions(),
        );
        $this->assertSame(
            ['$dayOfYear' => ['date' => '$d']],
            $func->dayOfYear('$d')->getConditions(),
        );
    }

    /**
     * Test B8 conditional/type operators render their $-operator documents.
     *
     * @return void
     */
    public function testConditionalAndTypeOperators(): void
    {
        $func = $this->functions;
        $branches = [['case' => ['$gt' => ['$a', 1]], 'then' => 'big']];

        $this->assertSame(
            ['$switch' => ['branches' => $branches]],
            $func->switchExpr($branches)->getConditions(),
        );
        $this->assertSame(
            ['$switch' => ['branches' => $branches, 'default' => 'small']],
            $func->switchExpr($branches, 'small')->getConditions(),
        );
        $this->assertSame(['$toBool' => '$x'], $func->toBool('$x')->getConditions());
        $this->assertSame(['$toDate' => '$x'], $func->toDate('$x')->getConditions());
        $this->assertSame(['$toDecimal' => '$x'], $func->toDecimal('$x')->getConditions());
        $this->assertSame(['$toDouble' => '$x'], $func->toDouble('$x')->getConditions());
        $this->assertSame(['$toLong' => '$x'], $func->toLong('$x')->getConditions());
        $this->assertSame(['$toObjectId' => '$x'], $func->toObjectId('$x')->getConditions());
        $this->assertSame(['$isNumber' => '$x'], $func->isNumber('$x')->getConditions());
    }

    /**
     * Test B9 accumulator operators render their $-operator documents.
     *
     * @return void
     */
    public function testAccumulatorOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(['$push' => '$x'], $func->push('$x')->getConditions());
        $this->assertSame(['$addToSet' => '$x'], $func->addToSet('$x')->getConditions());
        $this->assertSame(['$first' => '$x'], $func->first('$x')->getConditions());
        $this->assertSame(['$last' => '$x'], $func->last('$x')->getConditions());
        $this->assertSame(
            ['$firstN' => ['input' => '$x', 'n' => 2]],
            $func->firstN('$x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$lastN' => ['input' => '$x', 'n' => 2]],
            $func->lastN('$x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$maxN' => ['input' => '$x', 'n' => 2]],
            $func->maxN('$x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$minN' => ['input' => '$x', 'n' => 2]],
            $func->minN('$x', 2)->getConditions(),
        );
        $this->assertSame(['$stdDevPop' => '$x'], $func->stdDevPop('$x')->getConditions());
        $this->assertSame(['$stdDevSamp' => '$x'], $func->stdDevSamp('$x')->getConditions());
        $this->assertSame(
            ['$mergeObjects' => ['$a', '$b']],
            $func->mergeObjects('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$median' => ['input' => '$x', 'method' => 'approximate']],
            $func->median('$x')->getConditions(),
        );
        $this->assertSame(
            ['$percentile' => ['input' => '$x', 'p' => [0.5], 'method' => 'approximate']],
            $func->percentile('$x', [0.5])->getConditions(),
        );
        $this->assertSame(
            ['$top' => ['sortBy' => ['score' => -1], 'output' => '$player']],
            $func->top('$player', ['score' => -1])->getConditions(),
        );
        $this->assertSame(
            ['$topN' => ['n' => 3, 'sortBy' => ['score' => -1], 'output' => '$player']],
            $func->topN(3, ['score' => -1], '$player')->getConditions(),
        );
        $this->assertSame(
            ['$bottom' => ['sortBy' => ['score' => -1], 'output' => '$player']],
            $func->bottom('$player', ['score' => -1])->getConditions(),
        );
        $this->assertSame(
            ['$bottomN' => ['n' => 3, 'sortBy' => ['score' => -1], 'output' => '$player']],
            $func->bottomN(3, ['score' => -1], '$player')->getConditions(),
        );
        $this->assertSame(
            ['$covariancePop' => ['$a', '$b']],
            $func->covariancePop('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$covarianceSamp' => ['$a', '$b']],
            $func->covarianceSamp('$a', '$b')->getConditions(),
        );
    }

    /**
     * Test B10 custom/misc operators render their $-operator documents.
     *
     * @return void
     */
    public function testCustomAndMiscOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(
            [
                '$accumulator' => [
                    'init' => 'initFn',
                    'accumulate' => 'accFn',
                    'accumulateArgs' => ['$x'],
                    'merge' => 'mergeFn',
                    'lang' => 'js',
                ],
            ],
            $func->accumulator('initFn', 'accFn', ['$x'], 'mergeFn')->getConditions(),
        );
        $this->assertSame(
            ['$function' => ['body' => 'function(x) { return x; }', 'args' => ['$x'], 'lang' => 'js']],
            $func->functionOperator('function(x) { return x; }', ['$x'])->getConditions(),
        );
        $this->assertSame(
            ['$let' => ['vars' => ['a' => 1], 'in' => '$out']],
            $func->let(['a' => 1], '$out')->getConditions(),
        );
        $this->assertSame(['$meta' => 'textScore'], $func->meta('textScore')->getConditions());
        $this->assertSame(
            ['$setField' => ['field' => 'f', 'input' => '$$ROOT', 'value' => '$v']],
            $func->setField('f', '$v')->getConditions(),
        );
        $this->assertSame(
            ['$setField' => ['field' => 'f', 'input' => '$doc', 'value' => '$v']],
            $func->setField('f', '$v', '$doc')->getConditions(),
        );
        $this->assertSame(
            ['$unsetField' => ['field' => 'f', 'input' => '$$ROOT']],
            $func->unsetField('f')->getConditions(),
        );
        $this->assertSame(
            ['$unsetField' => ['field' => 'f', 'input' => '$doc']],
            $func->unsetField('f', '$doc')->getConditions(),
        );
    }

    /**
     * Test timestamp operators render their BSON timestamp reads.
     *
     * @return void
     */
    public function testTimestampOperators(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$tsSecond' => '$ts'],
            $func->tsSecond('$ts')->getConditions(),
        );
        $this->assertSame(
            ['$tsIncrement' => '$ts'],
            $func->tsIncrement('$ts')->getConditions(),
        );
    }

    /**
     * Test bitwise single-operand and n-ary forms.
     *
     * @return void
     */
    public function testBitwiseSingleAndNaryForms(): void
    {
        $func = $this->functions;

        $this->assertSame(['$bitAnd' => '$mask'], $func->bitAnd('$mask')->getConditions());
        $this->assertSame(['$bitAnd' => [0, 127, 5]], $func->bitAnd(0, 127, 5)->getConditions());
        $this->assertSame(['$bitOr' => '$mask'], $func->bitOr('$mask')->getConditions());
        $this->assertSame(['$bitOr' => [0, 127, 5]], $func->bitOr(0, 127, 5)->getConditions());
        $this->assertSame(['$bitXor' => '$mask'], $func->bitXor('$mask')->getConditions());
        $this->assertSame(['$bitXor' => [0, 127, 5]], $func->bitXor(0, 127, 5)->getConditions());
    }

    /**
     * Test set operators with one and three inputs.
     *
     * @return void
     */
    public function testSetNaryForms(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$setUnion' => ['$a', '$b', '$c']],
            $func->setUnion('$a', '$b', '$c')->getConditions(),
        );
        $this->assertSame(
            ['$setEquals' => ['$a', '$b', '$c']],
            $func->setEquals('$a', '$b', '$c')->getConditions(),
        );
        $this->assertSame(
            ['$setIntersection' => '$a'],
            $func->setIntersection('$a')->getConditions(),
        );
        $this->assertSame(
            ['$setIntersection' => ['$a', '$b', '$c']],
            $func->setIntersection('$a', '$b', '$c')->getConditions(),
        );
    }

    /**
     * Test element access, array check, and array size operators.
     *
     * @return void
     */
    public function testArrayElementAccessors(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$arrayElemAt' => ['$arr', 2]],
            $func->arrayElemAt('$arr', 2)->getConditions(),
        );
        $this->assertSame(
            ['$arrayElemAt' => ['$arr', -1]],
            $func->arrayElemAt('$arr', -1)->getConditions(),
        );
        $this->assertSame(['$isArray' => '$x'], $func->isArray('$x')->getConditions());
        $this->assertSame(['$size' => '$arr'], $func->arraySize('$arr')->getConditions());
        $this->assertSame(['$size' => '$arr'], $func->aggregate('$size', ['$arr'])->getConditions());
        $this->assertSame(['$size' => '$arr'], $func->size('$arr')->getConditions());
    }

    /**
     * Test filter() without an alias and with a limit.
     *
     * @return void
     */
    public function testFilterOptionalAsAndLimit(): void
    {
        $func = $this->functions;
        $cond = $func->eq('$$this.status', 'active');

        $this->assertSame(
            ['$filter' => ['input' => '$tags', 'cond' => ['$eq' => ['$$this.status', 'active']]]],
            $func->filter('$tags', $cond)->getConditions(),
        );
        $this->assertSame(
            ['$filter' => [
                'input' => '$tags',
                'as' => 'item',
                'cond' => ['$eq' => ['$$item.status', 'active']],
                'limit' => 2,
            ]],
            $func->filter('$tags', 'item', $func->eq('$$item.status', 'active'), 2)->getConditions(),
        );
        $this->assertSame(
            ['$filter' => [
                'input' => '$tags',
                'cond' => ['$eq' => ['$$this.status', 'active']],
                'limit' => 3,
            ]],
            $func->filter('$tags', null, $cond, 3)->getConditions(),
        );
    }

    /**
     * Test map() without an alias.
     *
     * @return void
     */
    public function testMapOptionalAs(): void
    {
        $func = $this->functions;
        $projection = ['id' => '$$this.id'];

        $this->assertSame(
            ['$map' => ['input' => '$tags', 'in' => $projection]],
            $func->map('$tags', $projection)->getConditions(),
        );
        $this->assertSame(
            ['$map' => ['input' => '$tags', 'as' => 'item', 'in' => ['id' => '$$item.id']]],
            $func->map('$tags', 'item', ['id' => '$$item.id'])->getConditions(),
        );
    }

    /**
     * Test arrayToObject() with the literal flag.
     *
     * @return void
     */
    public function testArrayToObjectLiteral(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$arrayToObject' => ['$literal' => '$arr']],
            $func->arrayToObject('$arr', true)->getConditions(),
        );
    }

    /**
     * Test indexOfArray() with start and start plus end bounds.
     *
     * @return void
     */
    public function testIndexOfArrayBounds(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$indexOfArray' => ['$arr', 'x', 2]],
            $func->indexOfArray('$arr', 'x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$indexOfArray' => ['$arr', 'x', 2, 5]],
            $func->indexOfArray('$arr', 'x', 2, 5)->getConditions(),
        );
        $this->assertSame(
            ['$indexOfArray' => ['$arr', 'x', '$pos']],
            $func->indexOfArray('$arr', 'x', '$pos')->getConditions(),
        );
    }

    /**
     * Test zip() with defaults and the longest-length flag.
     *
     * @return void
     */
    public function testZipFullForm(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$zip' => ['inputs' => ['$a', '$b'], 'defaults' => [0, 0], 'useLongestLength' => true]],
            $func->zip(['$a', '$b'], [0, 0], true)->getConditions(),
        );
    }

    /**
     * Test concatArrays() with one and three inputs.
     *
     * @return void
     */
    public function testConcatArraysArity(): void
    {
        $func = $this->functions;

        $this->assertSame(['$concatArrays' => '$a'], $func->concatArrays('$a')->getConditions());
        $this->assertSame(
            ['$concatArrays' => ['$a', '$b', '$c']],
            $func->concatArrays('$a', '$b', '$c')->getConditions(),
        );
    }

    /**
     * Test expression operands survive in range/slice/index positions.
     *
     * @return void
     */
    public function testExpressionBoundsArePreserved(): void
    {
        $func = $this->functions;

        $this->assertSame(['$range' => ['$start', '$end', '$step']], $func->range('$start', '$end', '$step')->getConditions());
        $this->assertSame(
            ['$slice' => ['$arr', '$pos', '$n']],
            $func->slice('$arr', '$n', '$pos')->getConditions(),
        );
        $this->assertSame(
            ['$indexOfBytes' => ['$s', 'x', '$start', '$end']],
            $func->indexOfBytes('$s', 'x', '$start', '$end')->getConditions(),
        );
        $this->assertSame(
            ['$indexOfCP' => ['$s', 'x', '$start', '$end']],
            $func->indexOfCP('$s', 'x', '$start', '$end')->getConditions(),
        );
    }

    /**
     * Test regexMatch() with options.
     *
     * @return void
     */
    public function testRegexMatchOptions(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$regexMatch' => ['input' => '$s', 'regex' => 'a+', 'options' => 'i']],
            $func->regexMatch('$s', 'a+', 'i')->getConditions(),
        );
    }

    /**
     * Test indexOfBytes()/indexOfCP() with start and start plus end bounds.
     *
     * @return void
     */
    public function testIndexOfBytesAndCPBounds(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$indexOfBytes' => ['$s', 'x', 2]],
            $func->indexOfBytes('$s', 'x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$indexOfBytes' => ['$s', 'x', 2, 5]],
            $func->indexOfBytes('$s', 'x', 2, 5)->getConditions(),
        );
        $this->assertSame(
            ['$indexOfCP' => ['$s', 'x', 2]],
            $func->indexOfCP('$s', 'x', 2)->getConditions(),
        );
        $this->assertSame(
            ['$indexOfCP' => ['$s', 'x', 2, 5]],
            $func->indexOfCP('$s', 'x', 2, 5)->getConditions(),
        );
    }

    /**
     * Test ltrim()/rtrim() with characters.
     *
     * @return void
     */
    public function testLtrimRtrimChars(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$ltrim' => ['input' => '$s', 'chars' => ' ']],
            $func->ltrim('$s', ' ')->getConditions(),
        );
        $this->assertSame(
            ['$rtrim' => ['input' => '$s', 'chars' => ' ']],
            $func->rtrim('$s', ' ')->getConditions(),
        );
    }

    /**
     * Test regexFind()/regexFindAll() with options.
     *
     * @return void
     */
    public function testRegexFindOptions(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$regexFind' => ['input' => '$s', 'regex' => 'a+', 'options' => 'i']],
            $func->regexFind('$s', 'a+', 'i')->getConditions(),
        );
        $this->assertSame(
            ['$regexFindAll' => ['input' => '$s', 'regex' => 'a+', 'options' => 'i']],
            $func->regexFindAll('$s', 'a+', 'i')->getConditions(),
        );
    }

    /**
     * Test dateSubtract() with and without a timezone.
     *
     * @return void
     */
    public function testDateSubtract(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateSubtract' => ['startDate' => '$d', 'unit' => 'day', 'amount' => 1]],
            $func->dateSubtract('$d', 'day', 1)->getConditions(),
        );
        $this->assertSame(
            ['$dateSubtract' => ['startDate' => '$d', 'unit' => 'day', 'amount' => 1, 'timezone' => 'Europe/Moscow']],
            $func->dateSubtract('$d', 'day', 1, 'Europe/Moscow')->getConditions(),
        );
    }

    /**
     * Test month()/year() with and without a timezone.
     *
     * @return void
     */
    public function testMonthAndYear(): void
    {
        $func = $this->functions;

        $this->assertSame(['$month' => ['date' => '$d']], $func->month('$d')->getConditions());
        $this->assertSame(
            ['$month' => ['date' => '$d', 'timezone' => 'Europe/Moscow']],
            $func->month('$d', 'Europe/Moscow')->getConditions(),
        );
        $this->assertSame(['$year' => ['date' => '$d']], $func->year('$d')->getConditions());
        $this->assertSame(
            ['$year' => ['date' => '$d', 'timezone' => 'Europe/Moscow']],
            $func->year('$d', 'Europe/Moscow')->getConditions(),
        );
    }

    /**
     * Test dateAdd() with a timezone.
     *
     * @return void
     */
    public function testDateAddTimezone(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateAdd' => ['startDate' => '$d', 'unit' => 'day', 'amount' => 1, 'timezone' => 'Europe/Moscow']],
            $func->dateAdd('$d', 'day', 1, 'Europe/Moscow')->getConditions(),
        );
    }

    /**
     * Test date part operators with a timezone.
     *
     * @return void
     */
    public function testDatePartOperatorsWithTimezone(): void
    {
        $func = $this->functions;
        $tz = 'Europe/Moscow';

        $this->assertSame(['$hour' => ['date' => '$d', 'timezone' => $tz]], $func->hour('$d', $tz)->getConditions());
        $this->assertSame(['$minute' => ['date' => '$d', 'timezone' => $tz]], $func->minute('$d', $tz)->getConditions());
        $this->assertSame(['$second' => ['date' => '$d', 'timezone' => $tz]], $func->second('$d', $tz)->getConditions());
        $this->assertSame(
            ['$millisecond' => ['date' => '$d', 'timezone' => $tz]],
            $func->millisecond('$d', $tz)->getConditions(),
        );
        $this->assertSame(['$week' => ['date' => '$d', 'timezone' => $tz]], $func->week('$d', $tz)->getConditions());
        $this->assertSame(
            ['$dayOfMonth' => ['date' => '$d', 'timezone' => $tz]],
            $func->dayOfMonth('$d', $tz)->getConditions(),
        );
        $this->assertSame(
            ['$dayOfYear' => ['date' => '$d', 'timezone' => $tz]],
            $func->dayOfYear('$d', $tz)->getConditions(),
        );
        $this->assertSame(['$isoWeek' => ['date' => '$d', 'timezone' => $tz]], $func->isoWeek('$d', $tz)->getConditions());
        $this->assertSame(
            ['$isoWeekYear' => ['date' => '$d', 'timezone' => $tz]],
            $func->isoWeekYear('$d', $tz)->getConditions(),
        );
        $this->assertSame(
            ['$isoDayOfWeek' => ['date' => '$d', 'timezone' => $tz]],
            $func->isoDayOfWeek('$d', $tz)->getConditions(),
        );
    }

    /**
     * Test dateToString() with format, timezone, and onNull.
     *
     * @return void
     */
    public function testDateToStringFullForm(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateToString' => ['date' => '$d', 'format' => '%Y-%m-%d', 'timezone' => 'Europe/Moscow', 'onNull' => 'n/a']],
            $func->dateToString('$d', '%Y-%m-%d', 'Europe/Moscow', 'n/a')->getConditions(),
        );
    }

    /**
     * Test dateFromString() with format, timezone, onError, and onNull.
     *
     * @return void
     */
    public function testDateFromStringFullForm(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateFromString' => [
                'dateString' => '$s',
                'format' => '%Y-%m-%d',
                'timezone' => 'Europe/Moscow',
                'onError' => 'bad',
                'onNull' => 'empty',
            ]],
            $func->dateFromString('$s', '%Y-%m-%d', 'Europe/Moscow', 'bad', 'empty')->getConditions(),
        );
    }

    /**
     * Test dateFromParts() and dateFromIsoWeekParts() with every field.
     *
     * @return void
     */
    public function testDateFromPartsFullForms(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateFromParts' => [
                'year' => 2024,
                'month' => 2,
                'day' => 15,
                'hour' => 1,
                'minute' => 5,
                'second' => 6,
                'millisecond' => 45,
                'timezone' => 'Europe/Moscow',
            ]],
            $func->dateFromParts(2024, 2, 15, 1, 5, 6, 45, 'Europe/Moscow')->getConditions(),
        );
        $this->assertSame(
            ['$dateFromParts' => [
                'isoWeekYear' => 2024,
                'isoWeek' => 2,
                'isoDayOfWeek' => 3,
                'hour' => 1,
                'minute' => 5,
                'second' => 6,
                'millisecond' => 45,
                'timezone' => 'Europe/Moscow',
            ]],
            $func->dateFromIsoWeekParts(2024, 2, 3, 1, 5, 6, 45, 'Europe/Moscow')->getConditions(),
        );
    }

    /**
     * Test dateToParts() with timezone and ISO week fields.
     *
     * @return void
     */
    public function testDateToPartsFullForm(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateToParts' => ['date' => '$d', 'timezone' => 'Europe/Moscow', 'iso8601' => true]],
            $func->dateToParts('$d', 'Europe/Moscow', true)->getConditions(),
        );
    }

    /**
     * Test dateTrunc() with bin size, timezone, and start of week.
     *
     * @return void
     */
    public function testDateTruncForms(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$dateTrunc' => ['date' => '$d', 'unit' => 'day', 'binSize' => 7]],
            $func->dateTrunc('$d', 'day', 7)->getConditions(),
        );
        $this->assertSame(
            ['$dateTrunc' => ['date' => '$d', 'unit' => 'week', 'binSize' => 2, 'timezone' => 'Europe/Moscow', 'startOfWeek' => 'mon']],
            $func->dateTrunc('$d', 'week', 2, 'Europe/Moscow', 'mon')->getConditions(),
        );
    }

    /**
     * Test cast() with onError and onNull options.
     *
     * @return void
     */
    public function testCastOptions(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$convert' => ['input' => '$age', 'to' => 'int', 'onError' => 0, 'onNull' => 0]],
            $func->cast('$age', 'int', 0, 0)->getConditions(),
        );
        $this->assertSame(
            ['$convert' => ['input' => '$age', 'to' => 'int', 'onError' => 'bad']],
            $func->cast('$age', 'int', 'bad')->getConditions(),
        );
    }

    /**
     * Test coalesce() renders the `$ifNull` operator.
     *
     * @return void
     */
    public function testIfNullBridging(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$ifNull' => ['$nickname', 'anon']],
            $func->coalesce(['$nickname', 'anon'])->getConditions(),
        );
    }

    /**
     * Test stdDevPop()/stdDevSamp() with several expressions.
     *
     * @return void
     */
    public function testStdDevNaryForms(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$stdDevPop' => ['$a', '$b']],
            $func->stdDevPop('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$stdDevSamp' => ['$a', '$b']],
            $func->stdDevSamp('$a', '$b')->getConditions(),
        );
    }

    /**
     * Test sum()/avg() with an expression list.
     *
     * @return void
     */
    public function testSumAvgExpressionLists(): void
    {
        $func = $this->functions;

        $this->assertSame(['$sum' => ['$a', '$b']], $func->sum(['$a', '$b'])->getConditions());
        $this->assertSame(['$avg' => ['$a', '$b']], $func->avg(['$a', '$b'])->getConditions());
    }

    /**
     * Test mergeObjects() with one, two, and zero documents.
     *
     * A single document renders bare (the `$group` accumulator form) while
     * several documents render as an array (the expression form).
     *
     * @return void
     */
    public function testMergeObjectsArity(): void
    {
        $func = $this->functions;

        $this->assertSame(['$mergeObjects' => '$a'], $func->mergeObjects('$a')->getConditions());
        $this->assertSame(
            ['$mergeObjects' => ['$a', '$b']],
            $func->mergeObjects('$a', '$b')->getConditions(),
        );
        $this->assertEquals(
            ['$mergeObjects' => (object)[]],
            $func->mergeObjects()->getConditions(),
        );
    }

    /**
     * Test getField() with and without an input document.
     *
     * @return void
     */
    public function testGetField(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$getField' => 'meta'],
            $func->getField('meta')->getConditions(),
        );
        $this->assertSame(
            ['$getField' => ['field' => 'meta', 'input' => '$doc']],
            $func->getField('meta', '$doc')->getConditions(),
        );
    }

    /**
     * Test accumulator() with init args, finalize, and a custom language.
     *
     * @return void
     */
    public function testAccumulatorFullForm(): void
    {
        $func = $this->functions;

        $this->assertSame(
            [
                '$accumulator' => [
                    'init' => 'initFn',
                    'initArgs' => ['$x'],
                    'accumulate' => 'accFn',
                    'accumulateArgs' => ['$y'],
                    'merge' => 'mergeFn',
                    'finalize' => 'finalFn',
                    'lang' => 'js',
                ],
            ],
            $func->accumulator('initFn', 'accFn', ['$y'], 'mergeFn', ['$x'], 'finalFn')->getConditions(),
        );
        $this->assertSame(
            [
                '$function' => ['body' => 'function(x) { return x; }', 'args' => ['$x'], 'lang' => 'python'],
            ],
            $func->functionOperator('function(x) { return x; }', ['$x'], 'python')->getConditions(),
        );
        $this->assertSame(['$meta' => 'indexKey'], $func->meta('indexKey')->getConditions());
    }

    /**
     * Test the magic fallback with several arguments and a spec object.
     *
     * @return void
     */
    public function testMagicCallForms(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$myCustomOp' => ['$a', '$b']],
            $func->myCustomOp('$a', '$b')->getConditions(),
        );
        $this->assertSame(
            ['$firstN' => ['input' => '$x', 'n' => 2]],
            $func->aggregate('firstN', [['input' => '$x', 'n' => 2]])->getConditions(),
        );
    }

    /**
     * Test nested composition of operators.
     *
     * @return void
     */
    public function testNestedComposition(): void
    {
        $func = $this->functions;

        $this->assertSame(
            ['$month' => ['date' => ['$dateFromString' => ['dateString' => '$s']]]],
            $func->month($func->dateFromString('$s'))->getConditions(),
        );
        $this->assertSame(
            ['$regexFind' => [
                'input' => ['$concat' => ['$first', '$last']],
                'regex' => '^a',
                'options' => 'i',
            ]],
            $func->regexFind($func->concat(['$first', '$last']), '^a', 'i')->getConditions(),
        );
        $this->assertSame(
            ['$arrayElemAt' => [
                ['$filter' => [
                    'input' => '$items',
                    'cond' => ['$eq' => ['$$this.status', 'active']],
                ]],
                0,
            ]],
            $func->arrayElemAt($func->filter('$items', $func->eq('$$this.status', 'active')), 0)->getConditions(),
        );
    }
}
