<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use InvalidArgumentException;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\DatabaseUrl;
use Orbel\Filesystem\Folders;
use PDOException;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DatabaseUrlTest extends TestCase
{
    private const string INVALID = 'DATABASE_URL must be sqlite:path, postgres://user:password@host/name or '
        . 'mysql://user:password@host/name.';

    public function testTheFileOfSqliteStartsFromTheProjectInAFolderOfItsOwn(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-url-' . bin2hex(random_bytes(4));

        try {
            new DatabaseUrl('sqlite:storage/api.sqlite', $folder)->connect(5);
            self::assertFileExists($folder . '/storage/api.sqlite');
            self::assertSame(0o700, fileperms($folder . '/storage') & 0o777);
            new DatabaseUrl("sqlite:{$folder}/other/api.sqlite", '/nowhere')->connect(5);
            self::assertFileExists($folder . '/other/api.sqlite');
        } finally {
            Folders::remove($folder);
        }
    }

    public function testSqliteChecksTheForeignKeysAndWaitsForAnotherWriter(): void
    {
        $database = Database::open('sqlite::memory:', '/nowhere');

        self::assertSame([['foreign_keys' => 1]], $database->select('PRAGMA foreign_keys'));
        self::assertSame([['timeout' => 5000]], $database->select('PRAGMA busy_timeout'));
    }

    #[TestWith(['sqlite:storage/api.sqlite', 'sqlite::memory:'])]
    #[TestWith(['postgres://ada:secret@db:5432/shop', 'postgres://ada:secret@db:5432/shop_test'])]
    #[TestWith(['postgres://db/caf%C3%A9?sslmode=require', 'postgres://db/caf%C3%A9_test?sslmode=require'])]
    #[TestWith(['mysql://db/shop_test', 'mysql://db/shop_test_test'])]
    #[TestWith(['', ''])]
    public function testTheTestsHaveADatabaseOfTheirOwnBesideTheOneOfTheApi(string $url, string $expected): void
    {
        self::assertSame($expected, DatabaseUrl::forTests($url));
    }

    #[TestWith([''])]
    #[TestWith(['sqlite:'])]
    #[TestWith(['oracle://ada:secret@db/shop'])]
    #[TestWith(['postgres://ada:secret@/shop'])]
    #[TestWith(['mysql://ada:secret@db'])]
    #[TestWith(['mysql://ada:secret@db/'])]
    #[TestWith(['db/shop'])]
    public function testAnotherAddressIsRefusedWithoutItsPassword(string $url): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(self::INVALID));

        new DatabaseUrl($url, '');
    }

    #[TestWith(['sqlite:../api.sqlite'])]
    #[TestWith(['sqlite:php://memory'])]
    #[TestWith(['sqlite://share/api.sqlite'])]
    #[TestWith(['mysql://db/shop%3Bhost=evil'])]
    #[TestWith(['postgres://db/shop%0Ahost=evil'])]
    #[TestWith(['postgres://db;host=evil/shop'])]
    #[TestWith(['postgres://db/shop?sslmode=require%3Bhost=evil'])]
    #[TestWith(['postgres://db/shop?sslrootcert=/ca.pem%3Bhost=evil'])]
    #[TestWith(['postgres://db/shop?sslmode[]=require'])]
    public function testAPartThatWouldReachAnotherPlaceIsRefused(string $url): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(self::INVALID));

        new DatabaseUrl($url, '')->connect(5);
    }

    public function testAServerIsReachedAtItsHostAndPort(): void
    {
        // Nothing listens on port 1: the driver of the server tries it and refuses the connection.
        $this->expectException(PDOException::class);

        new DatabaseUrl('mysql://127.0.0.1:1/shop?ssl-ca=certs/ca.pem', '/srv/api')->connect(5);
    }

    #[RunInSeparateProcess]
    public function testPostgresNamesTheExtensionsThatPhpMisses(): void
    {
        require __DIR__ . '/../../Fixtures/no-extension.php';

        $this->expectExceptionObject(
            new DatabaseException('PostgreSQL needs the extensions pgsql and sockets of PHP.'),
        );

        new DatabaseUrl('postgres://ada:p%40ss@db/shop?sslmode=require&sslrootcert=system', '')->connect(5);
    }
}
