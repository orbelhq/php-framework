<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PostgreSqlTest extends TestCase
{
    #[TestDox('Reads the state $state as $failure')]
    #[TestWith(['23505', Failure::Duplicate])]
    #[TestWith(['40P01', Failure::Deadlock])]
    #[TestWith(['22P02', Failure::WrongValue])]
    #[TestWith(['55P03', Failure::LockTimeout])]
    #[TestWith(['57P01', Failure::ConnectionLost])]
    #[TestWith(['42P01', Failure::MissingTable])]
    public function testKnowsWhyAStatementFailed(string $state, Failure $failure): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);

        self::assertSame($failure, $engine->failure(new SqlError($state, 'It failed.')));
    }

    #[TestDox('Can answer later after $sentence: $isTemporary')]
    #[TestWith(['Connection refused', true])]
    #[TestWith(['SSL SYSCALL error: Connection reset by peer', true])]
    #[TestWith(['FATAL:  the database system is starting up', true])]
    #[TestWith(['FATAL:  the database system is shutting down', true])]
    #[TestWith(['FATAL:  the database system is in recovery mode', true])]
    #[TestWith(['FATAL:  the database system is not yet accepting connections', true])]
    #[TestWith(['FATAL:  sorry, too many clients already', true])]
    #[TestWith(['FATAL:  remaining connection slots are reserved for roles with the SUPERUSER attribute', true])]
    #[TestWith(['FATAL:  terminating connection due to administrator command', true])]
    #[TestWith(['could not translate host name "certificates.invalid" to address', true])]
    #[TestWith(['SSL error: certificate verify failed', false])]
    #[TestWith(['server certificate for "a" does not match host name "b"', false])]
    #[TestWith(['FATAL:  password authentication failed for user "ann"', false])]
    #[TestWith(['server does not support SSL, but SSL was required', false])]
    public function testKnowsWhetherAServerCanAnswerLater(string $sentence, bool $isTemporary): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);

        self::assertSame($isTemporary, $engine->isTemporary(new SqlError('08006', $sentence)));
    }

    #[TestDox('Says why the lock of a migrate gives $state')]
    #[TestWith(['55P03', 'Another migrate has been running for an hour.'])]
    #[TestWith(['57P01', 'SQL error 57P01'])]
    public function testDoesNotMigrateWithoutItsLock(string $state, string $sentence): void
    {
        $server = self::createStub(OpenConnection::class);
        $isLock = static fn(string $sql): bool => str_contains($sql, 'pg_advisory_xact_lock');
        $server->method('run')->willReturnCallback(
            static fn(string $sql): null => $isLock($sql) ? throw new SqlError($state, 'It failed.') : null,
        );
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($sentence);

        $engine->migrate($server, static fn() => self::fail('It started.'));
    }

    #[TestDox('Sorts the texts of $column as the two other databases do')]
    #[TestWith(['title VARCHAR(200)'])]
    #[TestWith(['title TEXT'])]
    public function testSortsTheTextsAsTheTwoOtherDatabases(string $column): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'postgresql://ann@db/shop', []);
        $files = ["ALTER TABLE books ADD {$column}", "ALTER TABLE books ADD {$column};"];

        self::assertSame([
            "ALTER TABLE books ADD {$column} COLLATE \"C\"",
            "ALTER TABLE books ADD {$column} COLLATE \"C\";",
        ], array_merge(...array_map($engine->steps(...), $files)));
    }
}
