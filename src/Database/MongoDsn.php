<?php
declare(strict_types=1);

namespace Crustum\Mongo\Database;

use InvalidArgumentException;

/**
 * Dependency-free parser/builder for MongoDB connection strings.
 *
 * Covers both `mongodb://` (single- and multi-host) and `mongodb+srv://`
 * forms, which Cake's `StaticConfigTrait::parseDsn()` rejects (`+` in the
 * scheme, comma-separated hosts). `parse()` returns decomposed connection
 * config keys consumed by `MongoDriver::buildDsn()`, the migrator, and
 * tooling; `build()` renders them back. ext-mongodb remains the authority
 * at connect time — this class never validates reachability.
 *
 * Shape:
 * ```
 * [
 *   'scheme' => 'mongodb'|'mongodb+srv',
 *   'username' => ?string,   // urldecoded
 *   'password' => ?string,   // urldecoded
 *   'hosts' => list<string>, // each `host` or `host:port`
 *   'database' => ?string,
 *   'options' => array<string, string>,
 * ]
 * ```
 */
final class MongoDsn
{
    /**
     * Supported schemes.
     */
    protected const array SCHEMES = ['mongodb', 'mongodb+srv'];

    /**
     * Parses a MongoDB connection string into decomposed config keys.
     *
     * @param string $url Connection string.
     * @return array{scheme: string, username: ?string, password: ?string, hosts: list<string>, database: ?string, options: array<string, string>}
     * @throws \InvalidArgumentException On unsupported scheme or malformed input.
     */
    public static function parse(string $url): array
    {
        $pattern = '~^(?P<scheme>mongodb(?:\+srv)?)://(?:(?P<auth>[^@]*)@)?(?P<hosts>[^/?#]*)(?:/(?P<database>[^?#]*))?(?:\?(?P<query>[^#]*))?$~';
        if (preg_match($pattern, $url, $m) !== 1 || !in_array($m['scheme'], self::SCHEMES, true)) {
            throw new InvalidArgumentException(sprintf('Unsupported MongoDB connection string `%s`.', $url));
        }

        $username = null;
        $password = null;

        if ($m['auth'] !== '') {
            $parts = explode(':', $m['auth'], 2);
            $username = rawurldecode($parts[0]);
            $password = isset($parts[1]) ? rawurldecode($parts[1]) : null;
        }

        $hosts = array_values(array_filter(
            array_map(trim(...), explode(',', $m['hosts'])),
            static fn(string $host): bool => $host !== '',
        ));
        if ($hosts === []) {
            throw new InvalidArgumentException(sprintf('MongoDB connection string `%s` has no hosts.', $url));
        }

        $database = ($m['database'] ?? '') !== '' ? rawurldecode($m['database']) : null;

        $options = [];
        if (($m['query'] ?? '') !== '') {
            parse_str($m['query'], $parsed);
            foreach ($parsed as $key => $value) {
                if (!is_scalar($value)) {
                    continue;
                }

                $options[(string)$key] = $value;
            }
        }

        return [
            'scheme' => $m['scheme'],
            'username' => $username,
            'password' => $password,
            'hosts' => $hosts,
            'database' => $database,
            'options' => $options,
        ];
    }

    /**
     * Renders decomposed config keys back into a connection string.
     *
     * Accepts the `parse()` shape; `hosts` also accepts a single
     * comma-separated string. Missing database/options are omitted.
     *
     * @param array<string, mixed> $config Decomposed config.
     * @return string Connection string.
     */
    public static function build(array $config): string
    {
        $scheme = (string)($config['scheme'] ?? 'mongodb');

        $credentials = '';
        if (isset($config['username']) && $config['username'] !== '') {
            $credentials = rawurlencode((string)$config['username']);
            if (isset($config['password']) && $config['password'] !== '') {
                $credentials .= ':' . rawurlencode((string)$config['password']);
            }

            $credentials .= '@';
        }

        $hosts = $config['hosts'] ?? null;
        if (is_string($hosts)) {
            $hosts = array_values(array_filter(
                array_map(trim(...), explode(',', $hosts)),
                static fn(string $host): bool => $host !== '',
            ));
        }

        if (!is_array($hosts) || $hosts === []) {
            $host = (string)($config['host'] ?? 'localhost');
            $port = $config['port'] ?? 27017;
            $hosts = ["{$host}:{$port}"];
        }

        $url = $scheme . '://' . $credentials . implode(',', $hosts);

        if (isset($config['database']) && $config['database'] !== '') {
            $url .= '/' . rawurlencode((string)$config['database']);
        }

        $options = $config['options'] ?? [];
        if (is_array($options) && $options !== []) {
            $url .= '?' . http_build_query($options);
        }

        return $url;
    }
}
