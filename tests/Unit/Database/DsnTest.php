<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Config\Env;
use Orbel\Database\Dsn;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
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
        $options = Dsn::fromEnv($env)->options;

        self::assertContains('/etc/ssl/db-ca.pem', $options);
        self::assertContains(true, $options);
        self::assertCount(2, $options);
    }
}
