<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Validation;

use Cake\I18n\Date as I18nDate;
use Cake\TestSuite\TestCase;
use Crustum\Mongo\Validation\MongoValidation;
use DateTimeImmutable;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests the MongoValidation class.
 */
#[CoversClass(MongoValidation::class)]
class MongoValidationTest extends TestCase
{
    /**
     * Test validId() accepts ObjectId instances and 24-hex strings.
     *
     * @param mixed $check The value to validate.
     * @param bool $expected The expected result.
     * @return void
     */
    #[DataProvider('validIdProvider')]
    public function testValidId(mixed $check, bool $expected): void
    {
        $this->assertSame($expected, MongoValidation::validId($check));
    }

    /**
     * Provides validId() cases.
     *
     * @return array<string, array{0: mixed, 1: bool}>
     */
    public static function validIdProvider(): array
    {
        return [
            'null' => [null, false],
            'empty string' => ['', false],
            'object id' => [new ObjectId('000000000000000000000001'), true],
            'valid hex' => ['000000000000000000000001', true],
            'short string' => ['abc', false],
            'non hex' => ['zzzzzzzzzzzzzzzzzzzzzzzz', false],
            'integer' => [123, false],
            'array' => [['000000000000000000000001'], false],
        ];
    }

    /**
     * Test date() accepts date objects and valid strings.
     *
     * @return void
     */
    public function testDate(): void
    {
        $this->assertTrue(MongoValidation::date(new I18nDate('2024-01-15')));
        $this->assertTrue(MongoValidation::date(new DateTimeImmutable('2024-01-15')));
        $this->assertTrue(MongoValidation::date('2024-01-15'));
        $this->assertFalse(MongoValidation::date('not-a-date'));
        $this->assertFalse(MongoValidation::date(123));
        $this->assertFalse(MongoValidation::date(null));
    }
}
