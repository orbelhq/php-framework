<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * The server of `POSTGRES_URL`, which the tests of the driver of PostgreSQL reach.
 */
final class ServerAddress
{
    private const string PARTS = '~^postgres://(?<user>.+):(?<password>.+)@(?<host>.+):(?<port>\d+)/(?<dbname>.+)$~';

    /**
     * @return array<string, string> as the connection takes them
     */
    public static function settings(): array
    {
        preg_match(self::PARTS, (string) getenv('POSTGRES_URL'), $found);

        return array_filter($found, is_string(...), ARRAY_FILTER_USE_KEY);
    }
}
