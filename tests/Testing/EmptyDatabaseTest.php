<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\ScalarQuery;
use Orbel\Testing\EmptyDatabase;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class EmptyDatabaseTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testIsBesideTheOneThatIsNamed(string $server): void
    {
        $database = new EmptyDatabase($server, []);

        self::assertNotSame($server, $database->address);
        self::assertSame(strstr($server, ':', true), strstr($database->address, ':', true));
        DatabaseUrl::engine('DATABASE_URL', $database->address, [])->open()->run('SELECT 1');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGoesAwayWithTheTestEvenWhenItIsUsed(string $server): void
    {
        $database = new EmptyDatabase($server, []);
        $address = $database->address;
        $connection = DatabaseUrl::engine('DATABASE_URL', $address, [])->open();
        $connection->run('SELECT 1');
        self::assertTrue(self::exists($address, $server));

        unset($database);

        self::assertFalse(self::exists($address, $server));
    }

    public function testIsAFileWhenTheProjectNamesNone(): void
    {
        self::assertStringStartsWith('sqlite:', new EmptyDatabase('', [])->address);
    }

    private static function exists(string $address, string $server): bool
    {
        if (str_starts_with($address, 'sqlite:')) {
            return is_file(substr($address, strlen('sqlite:')));
        }

        $names = str_starts_with($server, 'mysql:')
            ? 'SELECT schema_name AS name FROM information_schema.schemata'
            : 'SELECT datname AS name FROM pg_database';
        $question = "SELECT COUNT(*) FROM ({$names}) found WHERE name = '" . basename($address) . "'";

        return ScalarQuery::value(DatabaseUrl::engine('DATABASE_URL', $server, [])->open(), $question) === '1';
    }
}
