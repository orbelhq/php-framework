<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use LogicException;
use Orbel\Persistence\DatabaseError;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class DatabaseCheckTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWarnsAboutAnAccountThatCanDeleteATable(string $server): void
    {
        $reader = Reader::ofTheLogs();
        $base = TestDatabase::withCrates($server);

        $base->check()->warnAboutRights();

        $isServer = $base->connection->engine->name() !== 'sqlite';
        self::assertSame($isServer, str_contains($reader->text(), '"database.too_many_rights"'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesADatabaseWithoutItsTables(string $server): void
    {
        $check = TestDatabase::empty($server)->check();
        $check->refuseUnsafeServer();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Start the word migrate first');

        $check->refuseMissingTable();
    }

    public function testLetsTheServerStartBeforeItsDatabase(): void
    {
        $reader = Reader::ofTheLogs();
        $check = TestDatabase::unreachable()->check();

        $check->tolerateSilence($check->refuseUnsafeServer(...));

        $messages = array_column($reader->lines(), 'exception.message', 'event.name');
        self::assertSame(['exception'], array_keys($messages));
        self::assertStringContainsString('Connection refused', implode('', array_filter($messages, is_string(...))));
    }

    public function testDoesNotHideAnotherErrorOfTheDatabase(): void
    {
        $base = TestDatabase::empty('sqlite:');

        $this->expectException(DatabaseError::class);

        $base->check()->tolerateSilence(static fn() => $base->connection->script('SELECT nothing'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnAddressThatTheDatabaseRefuses(string $server): void
    {
        $check = TestDatabase::refused($server)->check();

        $this->expectException(DatabaseError::class);

        $check->tolerateSilence($check->refuseUnsafeServer(...));
    }
}
