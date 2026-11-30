<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database\Type;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\Driver\MongoDriver;
use Crustum\Mongo\Database\Type\TimeType;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test case for TimeType
 */
#[CoversClass(TimeType::class)]
class TimeTypeTest extends TestCase
{
    /**
     * @var \Crustum\Mongo\Database\Type\TimeType
     */
    protected TimeType $type;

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
        $this->type = new TimeType('time');
        $this->driver = $this->createStub(MongoDriver::class);
    }

    /**
     * Test toDatabase with a time string
     *
     * @return void
     */
    public function testToDatabaseWithString(): void
    {
        $this->assertSame('13:30:45', $this->type->toDatabase('13:30:45', $this->driver));
    }

    /**
     * Test toDatabase with a DateTime
     *
     * @return void
     */
    public function testToDatabaseWithDateTime(): void
    {
        $result = $this->type->toDatabase(new DateTime('2024-01-01 13:30:45'), $this->driver);
        $this->assertSame('13:30:45', $result);
    }

    /**
     * Test toDatabase with null
     *
     * @return void
     */
    public function testToDatabaseWithNull(): void
    {
        $this->assertNull($this->type->toDatabase(null, $this->driver));
    }

    /**
     * Test toDatabase with invalid value throws exception
     *
     * @return void
     */
    public function testToDatabaseWithInvalidValueThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->type->toDatabase(['time'], $this->driver);
    }

    /**
     * Test toPHP with a time string
     *
     * @return void
     */
    public function testToPHPWithString(): void
    {
        $result = $this->type->toPHP('13:30:45', $this->driver);
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('13:30:45', $result->format('H:i:s'));
    }

    /**
     * Test toPHP with null
     *
     * @return void
     */
    public function testToPHPWithNull(): void
    {
        $this->assertNull($this->type->toPHP(null, $this->driver));
    }

    /**
     * Test toPHP with an invalid string returns null
     *
     * @return void
     */
    public function testToPHPWithInvalidString(): void
    {
        $this->assertNull($this->type->toPHP('not-a-time', $this->driver));
    }

    /**
     * Test marshal with a time string
     *
     * @return void
     */
    public function testMarshalWithString(): void
    {
        $result = $this->type->marshal('09:15:30');
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('09:15:30', $result->format('H:i:s'));
    }

    /**
     * Test marshal with an array of parts
     *
     * @return void
     */
    public function testMarshalWithArray(): void
    {
        $result = $this->type->marshal(['hour' => 9, 'minute' => 15, 'second' => 30]);
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('09:15:30', $result->format('H:i:s'));
    }

    /**
     * Test marshal with null returns null
     *
     * @return void
     */
    public function testMarshalWithNull(): void
    {
        $this->assertNull($this->type->marshal(null));
    }

    /**
     * Test marshal with an invalid string returns null
     *
     * @return void
     */
    public function testMarshalWithInvalidString(): void
    {
        $this->assertNull($this->type->marshal('not-a-time'));
    }

    public function testManyToPHP(): void
    {
        $values = ['start' => '09:15:30', 'other' => 'x'];
        $result = $this->type->manyToPHP($values, ['start'], $this->driver);

        $this->assertInstanceOf(DateTimeInterface::class, $result['start']);
        $this->assertSame('09:15:30', $result['start']->format('H:i:s'));
        $this->assertSame('x', $result['other']);
    }

    public function testMarshalWithMeridianArray(): void
    {
        $result = $this->type->marshal(['hour' => 3, 'minute' => 30, 'second' => 0, 'meridian' => 'pm']);
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('15:30:00', $result->format('H:i:s'));
    }

    public function testMarshalWithLocaleParser(): void
    {
        $this->type->useLocaleParser()->setLocaleFormat('H.i.s');

        $result = $this->type->marshal('09.15.30');
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('09:15:30', $result->format('H:i:s'));
    }

    /**
     * Test toPHP with a DateTimeInterface returns it as-is
     *
     * @return void
     */
    public function testToPHPWithDateTime(): void
    {
        $date = new DateTimeImmutable('2024-01-01 13:30:45');
        $this->assertSame($date, $this->type->toPHP($date, $this->driver));
    }

    /**
     * Test manyToPHP skips fields missing from values
     *
     * @return void
     */
    public function testManyToPHPWithMissingField(): void
    {
        $result = $this->type->manyToPHP(['other' => 'x'], ['start'], $this->driver);
        $this->assertSame(['other' => 'x'], $result);
    }

    /**
     * Test marshal with a DateTimeInterface returns it as-is
     *
     * @return void
     */
    public function testMarshalWithDateTime(): void
    {
        $date = new DateTime('2024-01-01 13:30:45');
        $this->assertSame($date, $this->type->marshal($date));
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
     * Test marshal with non-array scalar returns null
     *
     * @return void
     */
    public function testMarshalWithInteger(): void
    {
        $this->assertNull($this->type->marshal(123));
    }

    /**
     * Test marshal with incomplete parts array returns null
     *
     * @return void
     */
    public function testMarshalWithIncompletePartsArray(): void
    {
        $this->assertNull($this->type->marshal(['hour' => 9]));
    }

    /**
     * Test marshal with meridian am converts 12 to 0
     *
     * @return void
     */
    public function testMarshalWithMeridianAmNoon(): void
    {
        $result = $this->type->marshal(['hour' => 12, 'minute' => 0, 'second' => 0, 'meridian' => 'am']);
        $this->assertInstanceOf(DateTimeInterface::class, $result);
        $this->assertSame('00:00:00', $result->format('H:i:s'));
    }

    /**
     * Test marshal with out-of-range time returns null
     *
     * @return void
     */
    public function testMarshalWithOutOfRangeTime(): void
    {
        $this->assertNull($this->type->marshal(['hour' => -1, 'minute' => 0, 'second' => 0]));
    }

    /**
     * Test marshal with locale parser enabled but no format returns null
     *
     * @return void
     */
    public function testMarshalWithLocaleParserAndNullFormat(): void
    {
        $type = new TimeType('time');
        $type->useLocaleParser();
        $this->assertNull($type->marshal('09:15:30'));
    }

    public function testGetTimeClassName(): void
    {
        $this->assertSame(DateTimeImmutable::class, $this->type->getTimeClassName());
    }
}
