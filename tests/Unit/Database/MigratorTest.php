<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\MigrationLock;
use Orbel\Tests\Contracts\MigratorContract;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Orbel\Tests\Fixtures\PostgresLock;
use Override;
use PHPUnit\Framework\Attributes\TestWith;

final class MigratorTest extends MigratorContract
{
    private const string BOUND = 'SET lock_timeout = 5000; SET statement_timeout = 0';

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

        new MigrationLock(new Database(new MysqlOnSqlite(hasLock: false)), 0)->hold(static fn(): bool => true);
    }

    public function testPostgresBoundsTheWaitForEachTable(): void
    {
        $server = new PostgresLock();
        new MigrationLock(new Database($server))->hold(static fn(): bool => true);
        $key = crc32('orbel.migrations');

        self::assertSame([
            self::BOUND,
            "SELECT pg_advisory_unlock({$key}); RESET lock_timeout; RESET statement_timeout",
        ], $server->scripts);
    }

    public function testItAsksForTheLockAgainUntilAnotherProcessGivesItBack(): void
    {
        $lock = new MigrationLock(new Database(new PostgresLock(refusals: 2)), 5);
        $startedAt = microtime(true);

        self::assertSame('done', $lock->hold(static fn(): string => 'done'));
        self::assertGreaterThanOrEqual(0.2, microtime(true) - $startedAt);
    }

    #[TestWith([true, 'CREATE INDEX CONCURRENTLY notes_title ON notes (title);'])]
    #[TestWith([true, 'create unique index concurrently if not exists notes_title on notes (title)'])]
    #[TestWith([true, "/* it's /* slow */; */ --;\nCREATE /* a */ INDEX -- don't\nCONCURRENTLY ON notes (title)"])]
    #[TestWith([true, 'DROP INDEX CONCURRENTLY notes_title'])]
    #[TestWith([true, 'REINDEX TABLE CONCURRENTLY notes'])]
    #[TestWith([true, 'REINDEX (VERBOSE) INDEX CONCURRENTLY notes_title'])]
    #[TestWith([true, 'REINDEX (CONCURRENTLY) TABLE notes'])]
    #[TestWith([true, 'REINDEX(VERBOSE, CONCURRENTLY on, TABLESPACE fast) TABLE notes'])]
    #[TestWith([true, 'ALTER TABLE "my notes" DETACH PARTITION app.old CONCURRENTLY'])]
    #[TestWith([true, 'ALTER TABLE IF EXISTS notes DETACH PARTITION old CONCURRENTLY'])]
    #[TestWith([false, 'ALTER TABLE notes ADD COLUMN body TEXT;'])]
    #[TestWith([false, "-- CREATE INDEX CONCURRENTLY\nALTER TABLE notes ADD COLUMN body TEXT;"])]
    #[TestWith([false, "ALTER TABLE notes -- concurrently\nADD COLUMN body TEXT;"])]
    #[TestWith([false, 'ALTER TABLE notes ADD COLUMN concurrently INT;'])]
    #[TestWith([false, "ALTER TABLE notes ADD COLUMN mode TEXT DEFAULT 'concurrently';"])]
    #[TestWith([false, 'COMMENT ON TABLE notes IS $$concurrently$$'])]
    #[TestWith([false, 'ALTER TABLE notes DETACH PARTITION old'])]
    #[TestWith([false, 'ALTER TABLE notes DETACH PARTITION concurrently'])]
    #[TestWith([false, 'CREATE INDEX concurrently_made ON notes (title)'])]
    #[TestWith([false, 'REINDEX TABLE notes'])]
    #[TestWith([false, 'REINDEX (CONCURRENTLY false) TABLE notes'])]
    #[TestWith([false, 'REINDEX (VERBOSE) TABLE notes -- (CONCURRENTLY)'])]
    public function testPostgresWaitsWithoutABoundForAConcurrentStatementAlone(bool $isPatient, string $sql): void
    {
        $this->write('0001_create_notes', "-- orbel:no-transaction\n" . $sql);
        $server = new PostgresLock();
        $this->migratorOf(new Database($server))->migrate();

        self::assertSame($isPatient, in_array('SET lock_timeout = 0', $server->scripts, true));
        self::assertSame($isPatient ? 2 : 1, count(array_keys($server->scripts, self::BOUND, true)));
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
