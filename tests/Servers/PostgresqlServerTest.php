<?php

declare(strict_types=1);

namespace Orbel\Tests\Servers;

use Orbel\Config\Env;
use Orbel\Database\Database;
use PHPUnit\Framework\TestCase;

/**
 * What PostgreSQL alone reads: the server of the CI, with the host and the account that the job gives both servers.
 */
final class PostgresqlServerTest extends TestCase
{
    public function testAnAuthorityInAFolderWithASpaceAndAQuoteIsReadInTheConnectionString(): void
    {
        // Unquoted, the server is not reached: libpq stops at the space. The file is used only for a server that
        // offers TLS.
        $env = new Env([
            ...getenv(),
            'DB_CONNECTION' => 'pgsql',
            'DB_PORT' => '5432',
            'DB_SSL_CA' => "/tmp/O'Brien certs/ca.pem",
        ]);

        self::assertSame([['one' => 1]], Database::fromEnv($env)->select('SELECT 1 AS one'));
    }
}
