<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use InvalidArgumentException;
use Orbel\Config\Env;
use Orbel\Database\DatabaseException;
use Orbel\Database\Dsn;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DsnTest extends TestCase
{
    public function testTlsIsOffByDefault(): void
    {
        $mysql = Dsn::fromEnv(new Env(['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'shop']));
        $pgsql = Dsn::fromEnv(new Env(['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'shop']));

        self::assertSame('mysql:host=127.0.0.1;port=3306;dbname=shop;charset=utf8mb4', $mysql->dsn);
        self::assertSame([], $mysql->options);
        self::assertSame('pgsql:host=127.0.0.1;port=5432;dbname=shop', $pgsql->dsn);
        self::assertSame('sqlite:shop.sqlite', Dsn::fromEnv(new Env(['DB_DATABASE' => 'shop.sqlite']))->dsn);
    }

    public function testEachDriverReadsAndChecksOnlyWhatItUses(): void
    {
        $sqlite = new Env(['DB_DATABASE' => 'database/api.sqlite', 'DB_HOST' => '', 'DB_SSL_CA' => 'data:,x']);

        self::assertSame('sqlite:database/api.sqlite', Dsn::fromEnv($sqlite)->dsn);
        self::assertStringContainsString(
            'dbname=../shop',
            Dsn::fromEnv(new Env(['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => '../shop']))->dsn,
        );
    }

    /**
     * @param array<string, string> $values
     */
    #[TestWith([['DB_DATABASE' => '../api.sqlite'], 'DB_DATABASE must be a path of this machine'])]
    #[TestWith([['DB_CONNECTION' => 'mysql', 'DB_HOST' => 'db/x'], 'DB_HOST must be a host name or an IP address'])]
    #[TestWith([['DB_CONNECTION' => 'pgsql', 'DB_HOST' => 'db;x'], 'DB_HOST must be a host name or an IP address'])]
    #[TestWith([['DB_CONNECTION' => 'mysql', 'DB_SSL_CA' => 'php://x'], 'DB_SSL_CA must be a path'])]
    public function testAValueThatCouldReachAnotherPlaceIsRefused(array $values, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        Dsn::fromEnv(new Env($values));
    }

    #[TestWith(['mysql', 'DB_DATABASE', 'shop;host=evil'])]
    #[TestWith(['pgsql', 'DB_DATABASE', 'shop host=evil'])]
    #[TestWith(['pgsql', 'DB_SSL_MODE', 'require;host=evil'])]
    #[TestWith(['pgsql', 'DB_SSL_CA', '/ca.pem;host=evil'])]
    public function testAValueThatWouldAddASettingToTheDsnIsRefused(string $driver, string $name, string $value): void
    {
        $this->expectExceptionObject(
            new DatabaseException(sprintf('%s cannot hold a ";" or whitespace: "%s".', $name, $value)),
        );
        Dsn::fromEnv(new Env(['DB_CONNECTION' => $driver, $name => $value]));
    }

    public function testPostgresqlTakesTheModeAndTheAuthorityOfTls(): void
    {
        $env = new Env([
            'DB_CONNECTION' => 'postgres',
            'DB_HOST' => 'db.example.com',
            'DB_DATABASE' => 'shop',
            'DB_SSL_MODE' => 'verify-full',
            'DB_SSL_CA' => '/etc/ssl/db-ca.pem',
        ]);

        self::assertSame(
            'pgsql:host=db.example.com;port=5432;dbname=shop;sslmode=verify-full;sslrootcert=/etc/ssl/db-ca.pem',
            Dsn::fromEnv($env)->dsn,
        );
    }

    #[RequiresPhpExtension('pdo_mysql')]
    public function testMysqlChecksTheServerCertificateAgainstTheAuthority(): void
    {
        $env = new Env(['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'shop', 'DB_SSL_CA' => '/etc/ssl/db-ca.pem']);

        self::assertSame(
            [Mysql::ATTR_SSL_CA => '/etc/ssl/db-ca.pem', Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true],
            Dsn::fromEnv($env)->options,
        );
    }

    #[RunInSeparateProcess]
    public function testWithoutPdoMysqlNoTlsOptionIsGiven(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/pdo_mysql.php';
        $env = new Env(['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'shop', 'DB_SSL_CA' => '/etc/ssl/db-ca.pem']);

        self::assertSame([], Dsn::fromEnv($env)->options);
    }
}
