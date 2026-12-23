<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use PDOException;
use PHPUnit\Framework\TestCase;

final class ConnectionServerTest extends TestCase
{
    private const array SESSION = [
        'mysql' => 'SELECT CONNECTION_ID() AS id',
        'pgsql' => 'SELECT pg_backend_pid() AS id',
    ];

    private const array CLOSE = ['mysql' => 'KILL %d', 'pgsql' => 'SELECT pg_terminate_backend(%d, 5000)'];

    public function testAConnectionThatTheServerClosedIsOpenedAgain(): void
    {
        $database = self::open();
        $driver = $database->driver();
        [['id' => $session]] = $database->select(self::SESSION[$driver] ?? '');
        self::assertIsInt($session);
        self::open()->runScript(sprintf(self::CLOSE[$driver] ?? '', $session));

        $database->recheck();

        self::assertSame(1, count($database->select('SELECT 1 AS one')));
    }

    public function testAnAuthorityThatIsNoFileStopsATlsConnection(): void
    {
        $this->expectException(PDOException::class);

        self::open('?sslmode=verify-full&sslrootcert=none.pem&ssl-ca=none.pem')->select('SELECT 1');
    }

    public function testAConnectionThatMustBeEncryptedNeverFallsBackToPlainText(): void
    {
        $this->expectException(PDOException::class);

        self::open('?sslmode=require&ssl-ca=/etc/hostname')->select('SELECT 1');
    }

    private static function open(string $options = ''): Database
    {
        return Database::open(getenv('DATABASE_URL') . $options, '/nowhere');
    }
}
