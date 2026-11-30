<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Type;

use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Type\DateType;
use InvalidArgumentException;
use MongoDB\BSON\UTCDateTime;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for DateType
 *
 * @rewritten-from \Doctrine\ODM\MongoDB\Tests\Types\DateTypeTest
 */
#[CoversClass(DateType::class)]
class DateTypeTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Type\DateType
     */
    protected DateType $type;

    /**
     * @var \Crustum\Mongo\Database\Driver\MongoDriver
     */
    protected MongoDriver $driver;

    /**
     * Set up before each test
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->type = new DateType('date');
        $this->driver = $this->createStub(MongoDriver::class);
    }

    /**
     * Test toDatabase with UTCDateTime
     *
     * @return void
     */
    public function testToDatabaseWithUTCDateTime(): void
    {
        $utcDateTime = new UTCDateTime();
        $result = $this->type->toDatabase($utcDateTime, $this->driver);
        $this->assertSame($utcDateTime, $result);
    }

    /**
     * Test toDatabase with DateTime
     *
     * @return void
     */
    public function testToDatabaseWithDateTime(): void
    {
        $dateTime = new DateTime('2024-01-01 12:00:00');
        $result = $this->type->toDatabase($dateTime, $this->driver);
        $this->assertInstanceOf(UTCDateTime::class, $result);
    }

    /**
     * Test toDatabase with string
     *
     * @return void
     */
    public function testToDatabaseWithString(): void
    {
        $string = '2024-01-01 12:00:00';
        $result = $this->type->toDatabase($string, $this->driver);
        $this->assertInstanceOf(UTCDateTime::class, $result);
    }

    /**
     * Test toDatabase with numeric timestamp
     *
     * @return void
     */
    public function testToDatabaseWithNumeric(): void
    {
        $timestamp = 1704110400;
        $result = $this->type->toDatabase($timestamp, $this->driver);
        $this->assertInstanceOf(UTCDateTime::class, $result);
    }

    /**
     * Test toDatabase with null
     *
     * @return void
     */
    public function testToDatabaseWithNull(): void
    {
        $result = $this->type->toDatabase(null, $this->driver);
        $this->assertNull($result);
    }

    /**
     * Test toDatabase with invalid string throws exception
     *
     * @return void
     */
    public function testToDatabaseWithInvalidStringThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->type->toDatabase('invalid date', $this->driver);
    }

    /**
     * Test toPHP with UTCDateTime
     *
     * @return void
     */
    public function testToPHPWithUTCDateTime(): void
    {
        $utcDateTime = new UTCDateTime();
        $result = $this->type->toPHP($utcDateTime, $this->driver);
        $this->assertInstanceOf(DateTime::class, $result);
    }

    /**
     * Test toPHP with null
     *
     * @return void
     */
    public function testToPHPWithNull(): void
    {
        $result = $this->type->toPHP(null, $this->driver);
        $this->assertNull($result);
    }

    /**
     * Test marshal with string
     *
     * @return void
     */
    public function testMarshalWithString(): void
    {
        $string = '2024-01-01 12:00:00';
        $result = $this->type->marshal($string);
        $this->assertInstanceOf(DateTime::class, $result);
    }

    /**
     * Test marshal with null
     *
     * @return void
     */
    public function testMarshalWithNull(): void
    {
        $result = $this->type->marshal(null);
        $this->assertNull($result);
    }

    public function testManyToPHP(): void
    {
        $values = ['created' => '2024-01-02 03:04:05', 'other' => 'x'];
        $result = $this->type->manyToPHP($values, ['created'], $this->driver);

        $this->assertInstanceOf(DateTime::class, $result['created']);
        $this->assertSame('x', $result['other']);
    }

    public function testMarshalWithPartsArray(): void
    {
        $this->assertSame(
            '2024-01-02',
            $this->type->marshal(['year' => 2024, 'month' => 1, 'day' => 2])->format('Y-m-d'),
        );
        $this->assertNull($this->type->marshal(['year' => 'x', 'month' => 1, 'day' => 2]));
    }

    public function testMarshalWithLocaleParser(): void
    {
        $this->type->useLocaleParser()->setLocaleFormat('d.m.Y');

        $result = $this->type->marshal('02.01.2024');
        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-01-02', $result->format('Y-m-d'));
    }

    public function testToDatabaseWithInvalidTypeThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->type->toDatabase(['2024-01-01'], $this->driver);
    }

    /**
     * Test toPHP with DateTimeInterface
     *
     * @return void
     */
    public function testToPHPWithDateTime(): void
    {
        $result = $this->type->toPHP(new DateTime('2024-06-01 10:00:00'), $this->driver);
        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-06-01', $result->format('Y-m-d'));
    }

    /**
     * Test toPHP with numeric timestamp
     *
     * @return void
     */
    public function testToPHPWithNumeric(): void
    {
        $result = $this->type->toPHP(1704110400, $this->driver);
        $this->assertInstanceOf(DateTime::class, $result);
    }

    /**
     * Test toPHP with date string
     *
     * @return void
     */
    public function testToPHPWithString(): void
    {
        $result = $this->type->toPHP('2024-01-02 03:04:05', $this->driver);
        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-01-02', $result->format('Y-m-d'));
    }

    /**
     * Test toPHP with invalid string returns null
     *
     * @return void
     */
    public function testToPHPWithInvalidString(): void
    {
        $this->assertNull($this->type->toPHP('not-a-date-value', $this->driver));
    }

    /**
     * Test toPHP with unsupported type returns null
     *
     * @return void
     */
    public function testToPHPWithUnsupportedType(): void
    {
        $this->assertNull($this->type->toPHP(['2024-01-01'], $this->driver));
    }

    /**
     * Test manyToPHP skips fields missing from values
     *
     * @return void
     */
    public function testManyToPHPWithMissingField(): void
    {
        $result = $this->type->manyToPHP(['other' => 'x'], ['created'], $this->driver);
        $this->assertSame(['other' => 'x'], $result);
    }

    /**
     * Test marshal with DateTimeInterface
     *
     * @return void
     */
    public function testMarshalWithDateTime(): void
    {
        $result = $this->type->marshal(new DateTime('2024-01-02 03:04:05'));
        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-01-02', $result->format('Y-m-d'));
    }

    /**
     * Test marshal with integer timestamp
     *
     * @return void
     */
    public function testMarshalWithInteger(): void
    {
        $result = $this->type->marshal(1704110400);
        $this->assertInstanceOf(DateTime::class, $result);
    }

    /**
     * Test marshal with numeric string timestamp
     *
     * @return void
     */
    public function testMarshalWithNumericString(): void
    {
        $result = $this->type->marshal('1704110400');
        $this->assertInstanceOf(DateTime::class, $result);
    }

    /**
     * Test marshal with locale parser enabled but no format returns null
     *
     * @return void
     */
    public function testMarshalWithLocaleParserAndNullFormat(): void
    {
        $type = new DateType('date');
        $type->useLocaleParser();
        $this->assertNull($type->marshal('2024-01-02'));
    }

    /**
     * Test marshal with unparsable string returns null
     *
     * @return void
     */
    public function testMarshalWithUnparsableString(): void
    {
        $this->assertNull($this->type->marshal('not-a-date-value'));
    }

    /**
     * Test marshal with non-array scalar returns null
     *
     * @return void
     */
    public function testMarshalWithFloat(): void
    {
        $this->assertNull($this->type->marshal(12.5));
    }

    /**
     * Test marshal with empty string returns null
     *
     * @return void
     */
    public function testMarshalWithEmptyString(): void
    {
        $this->assertNull($this->type->marshal(''));
    }

    /**
     * Test marshal with full date and time parts including meridian
     *
     * @return void
     */
    public function testMarshalWithPartsArrayAndMeridian(): void
    {
        $result = $this->type->marshal([
            'year' => 2024,
            'month' => 1,
            'day' => 2,
            'hour' => 3,
            'minute' => 4,
            'second' => 5,
            'meridian' => 'pm',
        ]);
        $this->assertInstanceOf(DateTime::class, $result);
        $this->assertSame('2024-01-02 15:04:05', $result->format('Y-m-d H:i:s'));
    }

    public function testGetDateClassName(): void
    {
        $this->assertSame(DateTime::class, $this->type->getDateClassName());
    }
}
