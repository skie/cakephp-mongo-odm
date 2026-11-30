<?php
declare(strict_types=1);

namespace Crustum\Mongo\Test\TestCase\Database;

use Cake\TestSuite\TestCase;
use Crustum\Mongo\Database\MongoDsn;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests the MongoDsn parser/builder.
 *
 * Covers both Atlas URL forms that Cake's `StaticConfigTrait::parseDsn()`
 * rejects (`mongodb+srv`, comma-separated hosts) — see `53-cakecore-dsn-parser`.
 */
#[CoversClass(MongoDsn::class)]
class MongoDsnTest extends TestCase
{
    /**
     * Single-host URL with credentials, database, and options.
     *
     * @return void
     */
    public function testParseSingleHost(): void
    {
        $parsed = MongoDsn::parse('mongodb://user:pass%40word@localhost:27017/mydb?ssl=true&authSource=admin');

        $this->assertSame('mongodb', $parsed['scheme']);
        $this->assertSame('user', $parsed['username']);
        $this->assertSame('pass@word', $parsed['password']);
        $this->assertSame(['localhost:27017'], $parsed['hosts']);
        $this->assertSame('mydb', $parsed['database']);
        $this->assertSame(['ssl' => 'true', 'authSource' => 'admin'], $parsed['options']);
    }

    /**
     * Multi-host Atlas standard form.
     *
     * @return void
     */
    public function testParseMultiHost(): void
    {
        $parsed = MongoDsn::parse(
            'mongodb://u:p@h1:27017,h2:27017,h3:27017/?ssl=true&replicaSet=rs0&authSource=admin',
        );

        $this->assertSame(['h1:27017', 'h2:27017', 'h3:27017'], $parsed['hosts']);
        $this->assertNull($parsed['database']);
        $this->assertSame('rs0', $parsed['options']['replicaSet']);
    }

    /**
     * SRV form: no ports, no database.
     *
     * @return void
     */
    public function testParseSrv(): void
    {
        $parsed = MongoDsn::parse('mongodb+srv://u:p@cluster0.example.net/?appName=Cluster0');

        $this->assertSame('mongodb+srv', $parsed['scheme']);
        $this->assertSame(['cluster0.example.net'], $parsed['hosts']);
        $this->assertSame(['appName' => 'Cluster0'], $parsed['options']);
    }

    /**
     * Bare host without credentials, database, or options.
     *
     * @return void
     */
    public function testParseMinimal(): void
    {
        $parsed = MongoDsn::parse('mongodb://127.0.0.1:27017');

        $this->assertNull($parsed['username']);
        $this->assertNull($parsed['password']);
        $this->assertSame(['127.0.0.1:27017'], $parsed['hosts']);
        $this->assertNull($parsed['database']);
        $this->assertSame([], $parsed['options']);
    }

    /**
     * Garbage and wrong schemes are rejected.
     *
     * @return void
     */
    public function testParseRejectsGarbage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MongoDsn::parse('mysql://u:p@localhost/db');
    }

    /**
     * Build renders decomposed keys; parse(build()) round-trips.
     *
     * @return void
     */
    public function testBuildAndRoundTrip(): void
    {
        $config = [
            'scheme' => 'mongodb',
            'username' => 'u',
            'password' => 'p',
            'hosts' => ['h1:27017', 'h2:27017'],
            'database' => 'mydb',
            'options' => ['ssl' => 'true', 'replicaSet' => 'rs0'],
        ];

        $built = MongoDsn::build($config);
        $this->assertSame('mongodb://u:p@h1:27017,h2:27017/mydb?ssl=true&replicaSet=rs0', $built);
        $this->assertSame($config, MongoDsn::parse($built));
    }

    /**
     * Build falls back to single host/port keys (legacy driver config shape).
     *
     * @return void
     */
    public function testBuildFromHostPort(): void
    {
        $built = MongoDsn::build(['host' => '127.0.0.1', 'port' => 27018]);

        $this->assertSame('mongodb://127.0.0.1:27018', $built);
    }

    /**
     * Encoded credentials and database name round-trip decoded.
     *
     * @return void
     */
    public function testEncodedCredentialsAndDatabase(): void
    {
        $parsed = MongoDsn::parse('mongodb://us%3Aer:p%40ss%2Fword@localhost:27017/my%20db');

        $this->assertSame('us:er', $parsed['username']);
        $this->assertSame('p@ss/word', $parsed['password']);
        $this->assertSame('my db', $parsed['database']);
        $this->assertSame(
            'mongodb://us%3Aer:p%40ss%2Fword@localhost:27017/my%20db',
            MongoDsn::build($parsed),
        );
    }

    /**
     * A connection string without hosts is rejected.
     *
     * @return void
     */
    public function testParseRejectsMissingHosts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no hosts');

        MongoDsn::parse('mongodb://?retryWrites=true');
    }

    /**
     * Non-scalar query options are skipped.
     *
     * @return void
     */
    public function testParseSkipsNonScalarOptions(): void
    {
        $parsed = MongoDsn::parse('mongodb://localhost:27017/mydb?flag=x&filter[a]=1');

        $this->assertSame(['flag' => 'x'], $parsed['options']);
    }

    /**
     * Build accepts a comma-separated hosts string.
     *
     * @return void
     */
    public function testBuildFromHostsString(): void
    {
        $built = MongoDsn::build(['hosts' => 'h1:27017, h2:27017', 'database' => 'mydb']);

        $this->assertSame('mongodb://h1:27017,h2:27017/mydb', $built);
    }

    /**
     * Build with a username but no password omits the colon.
     *
     * @return void
     */
    public function testBuildUsernameWithoutPassword(): void
    {
        $built = MongoDsn::build([
            'username' => 'u',
            'hosts' => ['h1:27017'],
            'database' => 'mydb',
        ]);

        $this->assertSame('mongodb://u@h1:27017/mydb', $built);
    }
}
