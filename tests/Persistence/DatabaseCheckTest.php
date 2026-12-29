<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use LogicException;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class DatabaseCheckTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWarnsAboutAnAccountThatCanDeleteATable(string $server): void
    {
        $reader = Reader::ofTheLogs();
        $base = TestDatabase::withCrates($server);

        self::checkOf($base)->warnAboutRights();

        $isServer = $base->connection->engine->name() !== 'sqlite';
        self::assertSame($isServer, str_contains($reader->text(), '"database.too_many_rights"'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesADatabaseWithoutItsTables(string $server): void
    {
        $check = self::checkOf(TestDatabase::empty($server));
        $check->refuseUnsafeServer();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Start the word migrate first');

        $check->refuseMissingTable();
    }

    public function testLetsTheServerStartBeforeItsDatabase(): void
    {
        $reader = Reader::ofTheLogs();
        $check = self::checkOf(TestDatabase::unreachable());

        $check->tolerateSilence($check->refuseUnsafeServer(...));

        $messages = array_column($reader->lines(), 'exception.message', 'event.name');
        self::assertSame(['exception'], array_keys($messages));
        self::assertStringContainsString('Connection refused', implode('', array_filter($messages, is_string(...))));
    }

    public function testDoesNotHideAnotherErrorOfTheDatabase(): void
    {
        $base = TestDatabase::empty('sqlite:');

        $this->expectException(DatabaseError::class);

        self::checkOf($base)->tolerateSilence(static fn() => $base->connection->script('SELECT nothing'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnAddressThatTheDatabaseRefuses(string $server): void
    {
        $check = self::checkOf(TestDatabase::refused($server));

        $this->expectException(DatabaseError::class);

        $check->tolerateSilence($check->refuseUnsafeServer(...));
    }

    private static function checkOf(TestDatabase $base): DatabaseCheck
    {
        return new DatabaseCheck($base->connection, Migrations::of($base->connection, TestDatabase::folder()));
    }
}
