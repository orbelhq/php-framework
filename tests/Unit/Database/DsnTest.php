<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use InvalidArgumentException;
use Orbel\Config\Env;
use Orbel\Database\DatabaseException;
use Orbel\Database\Dsn;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\EnvFile;
use Pdo\Mysql;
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

    public function testSqliteWithoutDbDatabaseHasAFileInTheStorageFolder(): void
    {
        $folder = EnvFile::folder();

        self::assertSame("sqlite:{$folder}/storage/database.sqlite", Dsn::fromEnv(EnvFile::load(''))->dsn);
        $elsewhere = EnvFile::load("STORAGE_PATH=/srv/api\n");

        self::assertSame('sqlite:/srv/api/database.sqlite', Dsn::fromEnv($elsewhere)->dsn);
        self::assertSame('sqlite:storage/database.sqlite', Dsn::fromEnv(new Env(['DB_DATABASE' => '']))->dsn);
    }

    public function testTheFolderOfASqliteFileIsCreatedBeforeTheConnection(): void
    {
        $folder = EnvFile::folder() . '/orbel-dsn-' . bin2hex(random_bytes(4));

        try {
            Dsn::createFolder(new Env(['DB_DATABASE' => $folder . '/nested/api.sqlite']));
            self::assertSame(0o700, fileperms($folder . '/nested') & 0o777);
        } finally {
            Folders::remove($folder);
        }
    }

    public function testNoFolderIsCreatedForADatabaseOnAServer(): void
    {
        $folder = (string) getcwd();
        $name = 'orbel-dsn-' . bin2hex(random_bytes(4));
        chdir(EnvFile::folder());

        try {
            Dsn::createFolder(new Env(['DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => $name . '/y']));
        } finally {
            chdir($folder);
        }

        self::assertDirectoryDoesNotExist(EnvFile::folder() . '/' . $name);
    }

    public function testSqliteKeepsADatabaseInMemory(): void
    {
        self::assertSame('sqlite::memory:', Dsn::fromEnv(EnvFile::load("DB_DATABASE=:memory:\n"))->dsn);
    }

    public function testARelativeAuthorityOfTlsIsAFileOfTheProject(): void
    {
        $env = EnvFile::load("DB_CONNECTION=pgsql\nDB_SSL_CA=My Certs/ca.pem\n");
        $ca = EnvFile::folder() . '/My Certs/ca.pem';

        self::assertStringEndsWith(";sslrootcert='{$ca}'", Dsn::fromEnv($env)->dsn);
    }

    public function testPostgresqlKeepsTheAuthoritiesOfTheSystem(): void
    {
        $env = EnvFile::load("DB_CONNECTION=pgsql\nDB_SSL_CA=system\n");

        self::assertStringEndsWith(";sslrootcert='system'", Dsn::fromEnv($env)->dsn);
    }

    public function testAQuoteOfTheAuthorityIsWrittenAsPostgresqlReadsIt(): void
    {
        $env = new Env(['DB_CONNECTION' => 'pgsql', 'DB_SSL_CA' => "/etc/o'brien\\ca.pem"]);

        self::assertStringEndsWith(";sslrootcert='/etc/o\\'brien\\\\ca.pem'", Dsn::fromEnv($env)->dsn);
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
    public function testAValueThatWouldAddASettingToTheDsnIsRefused(string $driver, string $name, string $value): void
    {
        $this->expectExceptionObject(
            new DatabaseException(sprintf('%s cannot hold a ";" or whitespace: "%s".', $name, $value)),
        );
        Dsn::fromEnv(new Env(['DB_CONNECTION' => $driver, $name => $value]));
    }

    public function testAnAuthorityThatWouldAddASettingToTheDsnIsRefused(): void
    {
        $this->expectExceptionObject(new DatabaseException('DB_SSL_CA cannot hold a ";": "/ca.pem;host=evil".'));
        Dsn::fromEnv(new Env(['DB_CONNECTION' => 'pgsql', 'DB_SSL_CA' => '/ca.pem;host=evil']));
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
            'pgsql:host=db.example.com;port=5432;dbname=shop;sslmode=verify-full;sslrootcert=\'/etc/ssl/db-ca.pem\'',
            Dsn::fromEnv($env)->dsn,
        );
    }

    public function testMysqlReadsARelativeAuthorityFromTheProject(): void
    {
        $env = EnvFile::load("DB_CONNECTION=mysql\nDB_SSL_CA=certs/ca.pem\n");

        self::assertSame(EnvFile::folder() . '/certs/ca.pem', Dsn::fromEnv($env)->options[Mysql::ATTR_SSL_CA]);
    }

    public function testMysqlChecksTheServerCertificateAgainstTheAuthority(): void
    {
        $env = new Env(['DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'shop', 'DB_SSL_CA' => '/etc/ssl/db-ca.pem']);

        self::assertSame(
            [Mysql::ATTR_SSL_CA => '/etc/ssl/db-ca.pem', Mysql::ATTR_SSL_VERIFY_SERVER_CERT => true],
            Dsn::fromEnv($env)->options,
        );
    }
}
