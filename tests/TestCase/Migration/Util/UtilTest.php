<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Migration\Util;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Migration\Config\Config;
use Crustum\Mongo\Migration\Util\Util;
use Crustum\Mongo\Test\TestCase\Migration\Stub\RecordedSeed;
use DateTime;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class UtilTest extends TestCase
{
    public function testGetCurrentTimestamp(): void
    {
        $dt = new DateTime('now', new DateTimeZone('UTC'));
        $expected = $dt->format(Util::DATE_FORMAT);

        $current = Util::getCurrentTimestamp();

        // Rather than using a strict equals, we use greater/lessthan checks to
        // prevent false positives when the test hits the edge of a second.
        $this->assertGreaterThanOrEqual($expected, $current);
        // We limit the assertion time to 2 seconds, which should never fail.
        $this->assertLessThanOrEqual($expected + 2, $current);
    }

    public function testGetVersionFromFileName(): void
    {
        $this->assertSame(20221130101652, Util::getVersionFromFileName('20221130101652_test.php'));
    }

    public function testGetVersionFromReadableFileName(): void
    {
        // Test readable format: 2024_12_08_120000_CreateUsersTable.php
        $this->assertSame(20241208120000, Util::getVersionFromFileName('2024_12_08_120000_CreateUsersTable.php'));
        $this->assertSame(20231225235959, Util::getVersionFromFileName('2023_12_25_235959_AddFieldToProducts.php'));
    }

    public function testGetVersionFromFileNameErrorNoVersion(): void
    {
        $this->expectException(RuntimeException::class);
        Util::getVersionFromFileName('foo.php');
    }

    public function testGetVersionFromFileNameErrorZeroVersion(): VoidCommand
    {
        $this->expectException(RuntimeException::class);
        Util::getVersionFromFileName('0_foo.php');
    }

    public static function providerMapClassNameToFileName(): array
    {
        return [
            ['CamelCase87afterSomeBooze', '/^\d{14}_camel_case_87after_some_booze\.php$/'],
            ['CreateUserTable', '/^\d{14}_create_user_table\.php$/'],
            ['LimitResourceNamesTo30Chars', '/^\d{14}_limit_resource_names_to_30_chars\.php$/'],
        ];
    }

    #[DataProvider('providerMapClassNameToFileName')]
    public function testMapClassNameToFileName(string $name, string $pattern): void
    {
        $this->assertMatchesRegularExpression($pattern, Util::mapClassNameToFileName($name));
    }

    public static function providerMapFileName(): array
    {
        return [
            ['20150902094024_create_user_table.php', 'CreateUserTable'],
            ['20150902102548_my_first_migration2.php', 'MyFirstMigration2'],
            ['20200412012035_camel_case_87after_some_booze.php', 'CamelCase87afterSomeBooze'],
            ['20200412012036_limit_resource_names_to_30_chars.php', 'LimitResourceNamesTo30Chars'],
            ['20200412012037_back_compat_names_to30_chars.php', 'BackCompatNamesTo30Chars'],
            ['20200412012037.php', 'V20200412012037'],
        ];
    }

    #[DataProvider('providerMapFileName')]
    public function testMapFileNameToClassName(string $fileName, string $className): void
    {
        $this->assertEquals($className, Util::mapFileNameToClassName($fileName));
    }

    public function testMapReadableFileNameToClassName(): void
    {
        // Test readable format: 2024_12_08_120000_CreateUsersTable.php
        $this->assertEquals('CreateUsersTable', Util::mapFileNameToClassName('2024_12_08_120000_CreateUsersTable.php'));
        $this->assertEquals('AddFieldToProducts', Util::mapFileNameToClassName('2023_12_25_235959_AddFieldToProducts.php'));
        $this->assertEquals('DropOrdersTable', Util::mapFileNameToClassName('2024_01_01_000000_DropOrdersTable.php'));
    }

    public function testGlobPath(): void
    {
        $files = Util::glob(__DIR__ . '/_files/migrations/empty.txt');
        $this->assertCount(1, $files);
        $this->assertEquals('empty.txt', basename($files[0]));

        $files = Util::glob(__DIR__ . '/_files/migrations/*.php');
        $this->assertCount(3, $files);
        $this->assertEquals('20120111235330_test_migration.php', basename($files[0]));
        $this->assertEquals('20120116183504_test_migration_2.php', basename($files[1]));
        $this->assertEquals('not_a_migration.php', basename($files[2]));
    }

    public function testGlobAll(): void
    {
        $files = Util::globAll([
            __DIR__ . '/_files/migrations/*.php',
            __DIR__ . '/_files/migrations/subdirectory/*.txt',
        ]);

        $this->assertCount(4, $files);
        $this->assertEquals('20120111235330_test_migration.php', basename($files[0]));
        $this->assertEquals('20120116183504_test_migration_2.php', basename($files[1]));
        $this->assertEquals('not_a_migration.php', basename($files[2]));
        $this->assertEquals('empty.txt', basename($files[3]));
    }

    public function testGetFiles(): void
    {
        $files = Util::getFiles([
            __DIR__ . '/_files/migrations',
            __DIR__ . '/_files/migrations/subdirectory',
            __DIR__ . '/_files/migrations/subdirectory',
        ]);

        $this->assertCount(4, $files);
        $this->assertEquals('20120111235330_test_migration.php', basename($files[0]));
        $this->assertEquals('20120116183504_test_migration_2.php', basename($files[1]));
        $this->assertEquals('not_a_migration.php', basename($files[2]));
        $this->assertEquals('foobar.php', basename($files[3]));
    }

    public function testIsValidMigrationFileName(): void
    {
        // Traditional format
        $this->assertTrue(Util::isValidMigrationFileName('20221130101652_create_users_table.php'));
        $this->assertTrue(Util::isValidMigrationFileName('20120111235330_test_migration.php'));

        // No name format
        $this->assertTrue(Util::isValidMigrationFileName('20221130101652.php'));

        // Readable format
        $this->assertTrue(Util::isValidMigrationFileName('2024_12_08_120000_CreateUsersTable.php'));
        $this->assertTrue(Util::isValidMigrationFileName('2023_12_25_235959_AddFieldToProducts.php'));

        // Invalid formats
        $this->assertFalse(Util::isValidMigrationFileName('not_a_migration.php'));
        $this->assertFalse(Util::isValidMigrationFileName('2024_12_08_120000_camelCaseShouldStartWithCapital.php'));
    }

    /**
     * Test seed file name validation.
     *
     * @return void
     */
    public function testIsValidSeedFileName(): void
    {
        $this->assertTrue(Util::isValidSeedFileName('UserSeeder.php'));
        $this->assertFalse(Util::isValidSeedFileName('not_a_seed.php'));
    }

    /**
     * Test glob returns an empty array without matches.
     *
     * @return void
     */
    public function testGlobNoMatches(): void
    {
        $this->assertSame([], Util::glob(__DIR__ . '/_files/migrations/*.none'));
    }

    /**
     * Test getCurrentTimestamp honors a seconds offset.
     *
     * @return void
     */
    public function testGetCurrentTimestampWithOffset(): void
    {
        $before = date('YmdHis', time() + 3600);
        $timestamp = Util::getCurrentTimestamp(3600);
        $after = date('YmdHis', time() + 3600);

        $this->assertGreaterThanOrEqual($before, $timestamp);
        $this->assertLessThanOrEqual($after, $timestamp);
    }

    /**
     * Test seed plugin resolution from the seed config.
     *
     * @return void
     */
    public function testGetSeedPlugin(): void
    {
        $seed = new RecordedSeed();
        $this->assertNull(Util::getSeedPlugin($seed));

        $seed->setConfig(new Config(['plugin' => null]));
        $this->assertNull(Util::getSeedPlugin($seed));

        $seed->setConfig(new Config(['plugin' => 'Migrator']));
        $this->assertSame('Migrator', Util::getSeedPlugin($seed));
    }

    /**
     * Test seed plugin matching incl. the legacy null-plugin rule.
     *
     * @return void
     */
    public function testMatchesSeedPlugin(): void
    {
        $this->assertTrue(Util::matchesSeedPlugin(null, null));
        $this->assertTrue(Util::matchesSeedPlugin('Migrator', 'Migrator'));
        $this->assertFalse(Util::matchesSeedPlugin('Shop', 'Migrator'));
        $this->assertTrue(Util::matchesSeedPlugin(null, 'Migrator'));
        $this->assertFalse(Util::matchesSeedPlugin('Migrator', null));
    }

    /**
     * Test the seed display name strips the Seed suffix.
     *
     * @return void
     */
    public function testGetSeedDisplayName(): void
    {
        $this->assertSame('User', Util::getSeedDisplayName('UserSeed'));
        $this->assertSame('UserSeeder', Util::getSeedDisplayName('UserSeeder'));
    }
}
