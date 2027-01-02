<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

/**
 * Says what a server is, and what it can lose.
 *
 * @internal
 */
final readonly class PostgreSqlServer
{
    private const int OLDEST = 160_000;

    /** They speak as PostgreSQL does, and do not keep all its promises (D11). */
    private const array OTHERS = ['CockroachDB', '-YB-'];

    public static function unsupportedReason(OpenConnection $server): string
    {
        $name = ScalarQuery::value($server, 'SELECT version()');
        $version = (int) ScalarQuery::value($server, 'SHOW server_version_num');
        $isAnother = array_any(self::OTHERS, static fn(string $other): bool => str_contains($name, $other));

        return match (true) {
            $isAnother => 'it is not PostgreSQL itself (D11)',
            $version < self::OLDEST => 'it is older than PostgreSQL 16 (D11)',
            default => '',
        };
    }

    public static function unsafeReason(OpenConnection $server): string
    {
        return ScalarQuery::value($server, 'SHOW fsync') === 'on'
            ? ''
            : 'fsync is off, so it can lose what it said it stored (D8)';
    }
}
