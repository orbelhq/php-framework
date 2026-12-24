<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\MigrationLock;
use Orbel\Database\Migrator;
use Orbel\Tests\Contracts\MigratorContract;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Orbel\Tests\Fixtures\PostgresLock;
use Orbel\Tests\Fixtures\SqlError;
use Override;

final class MigratorTest extends MigratorContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }

    public function testAFileThatFailsLeavesNothingOfItself(): void
    {
        $this->write('0002_broken', 'CREATE TABLE note_links (id INTEGER); INSERT INTO nowhere VALUES (1);');

        try {
            $this->migrator->migrate();
        } catch (DatabaseException) {
        }

        self::assertSame([], $this->database->select("SELECT * FROM sqlite_master WHERE name = 'note_links'"));
    }

    public function testItStopsWhenAnotherProcessMigratesForTooLong(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Another process has been applying the migrations for too long.'),
        );

        new Migrator(new Database(new MysqlOnSqlite(hasLock: false)), '')->migrate();
    }

    public function testPostgresWaitsForAnotherProcessThenForEachTable(): void
    {
        $server = new PostgresLock();
        new MigrationLock(new Database($server), 3)->hold(static fn(): bool => true);
        $key = crc32('orbel.migrations');

        self::assertSame([
            'SET lock_timeout = 3000; SET statement_timeout = 0',
            'SET lock_timeout = 5000; SET statement_timeout = 0',
            "SELECT pg_advisory_unlock({$key}); RESET lock_timeout; RESET statement_timeout",
        ], $server->scripts);
    }

    public function testPostgresStopsWhenAnotherProcessMigratesForTooLong(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Another process has been applying the migrations for too long.'),
        );

        new MigrationLock(new Database(new PostgresLock('55P03')))->hold(static fn(): bool => true);
    }

    public function testAnotherErrorOfTheLockIsNotHidden(): void
    {
        $this->expectException(SqlError::class);

        new MigrationLock(new Database(new PostgresLock('42501')))->hold(static fn(): bool => true);
    }

    public function testMysqlGivesItsLockBack(): void
    {
        $lock = new MigrationLock(new Database(new MysqlOnSqlite()));

        self::assertSame('done', $lock->hold(static fn(): string => 'done'));
    }

    public function testAFileOutsideATransactionIsRecordedOrSaysToUndoIt(): void
    {
        $this->write('0001_create_notes', "-- orbel:no-transaction\nCREATE TABLE notes (id INTEGER);");
        $this->write('0002_broken', "-- orbel:no-transaction\nINSERT INTO nowhere VALUES (1);");
        $migrator = $this->migratorOf(new Database(new MysqlOnSqlite()));

        try {
            $migrator->migrate();
            self::fail('The second file should fail.');
        } catch (DatabaseException $error) {
            self::assertStringEndsWith(
                ' It ran outside a transaction: undo what it left before you run it again.',
                $error->getMessage(),
            );
        }

        self::assertSame([true, false], array_map(is_string(...), array_values($migrator->status())));
    }

    /**
     * The first file records the second one, as another process would in the meantime.
     */
    public function testAFileOutsideATransactionThatIsRecordedMeanwhileIsNotRunAgain(): void
    {
        $record = "INSERT INTO migrations (name, applied_at) VALUES ('0002_once.sql', '2026-12-23 00:00:00');";
        $this->write('0001_race', "-- orbel:no-transaction\n" . $record);
        $this->write('0002_once', "-- orbel:no-transaction\nINSERT INTO nowhere VALUES (1);");

        $applied = $this->migratorOf(new Database(new MysqlOnSqlite()))->migrate();

        self::assertSame(['0001_create_notes.sql', '0001_race.sql'], $applied);
    }
}
