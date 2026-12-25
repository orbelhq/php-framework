<?php

declare(strict_types=1);

namespace Orbel\ServerTests\Postgres;

use Orbel\Database\Database;
use Orbel\Database\PostgresDriver;
use Orbel\Database\PostgresError;
use Orbel\Database\PostgresLink;
use Orbel\Tests\Fixtures\ServerAddress;
use PDOException;
use PgSql\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the driver of PostgreSQL gives, as PDO did.
 */
final class PostgresDriverTest extends TestCase
{
    /**
     * @param list<mixed> $values
     */
    #[TestWith(["9223372036854775807, 7::smallint, 42, '42'::oid", [PHP_INT_MAX, 7, 42, 42]])]
    #[TestWith(['true, false, NULL::boolean, NULL::int', [true, false, null, null]])]
    #[TestWith(["1.5::real, 0.1::float8, 'Infinity'::float8, '-Infinity'::real", [1.5, 0.1, INF, -INF]])]
    #[TestWith(["1.10::numeric, 'é'::text, '2026-12-25'::date, '{1,2}'::int[]", ['1.10', 'é', '2026-12-25', '{1,2}']])]
    #[TestWith(["'\\x00ff27'::bytea, ''::bytea, ''::text, '{\"a\": 1}'::jsonb", ["\0\xff'", '', '', '{"a": 1}']])]
    public function testAValueHasTheTypeOfItsColumn(string $columns, array $values): void
    {
        self::assertSame([$values], array_map(array_values(...), self::open()->select(
            "SELECT * FROM (VALUES ($columns)) AS row",
        )));
    }

    public function testANumberThatIsNoneIsAFloat(): void
    {
        [$row] = self::open()->select("SELECT 'NaN'::float8 AS nan");

        self::assertIsFloat($row['nan']);
        self::assertNan($row['nan']);
    }

    public function testEachRowIsReadAndTwoColumnsOfANameGiveTheLast(): void
    {
        self::assertSame(
            [['n' => 1, 'even' => false], ['n' => 2, 'even' => true]],
            self::open()->select('SELECT n::text, n % 2 = 0 AS even, n FROM generate_series(1, 2) AS n ORDER BY 3'),
        );
        self::assertSame([], self::open()->select('SELECT 1 AS one WHERE false'));
    }

    public function testAWriteTellsHowManyRowsItChanged(): void
    {
        $database = self::notes();

        self::assertSame(2, $database->run('INSERT INTO notes (title) VALUES (?), (?)', ['a', null]));
        self::assertSame(2, $database->lastId());
        $renaming = 'UPDATE notes SET title = :new WHERE title = :old';
        self::assertSame(1, $database->run($renaming, ['new' => 'b', 'old' => 'a']));
        self::assertSame(0, $database->run('DELETE FROM notes WHERE id = ?', [9]));
        self::assertSame([], $database->select('DELETE FROM notes WHERE id = 1'));
        self::assertSame([['id' => 2, 'title' => null]], $database->select('SELECT * FROM notes'));
    }

    public function testATransactionIsKeptOrUndone(): void
    {
        $database = self::notes();
        $keep = "INSERT INTO notes (title) VALUES ('kept')";
        $database->transaction(static fn(Database $open): int => $open->run($keep));

        try {
            $database->transaction(static function (Database $open): void {
                self::assertTrue($open->inTransaction());
                $open->run("INSERT INTO notes (title) VALUES ('undone')");
                $open->run('INSERT INTO notes (id) VALUES (1)');
            });
            self::fail('The id is taken.');
        } catch (PDOException $error) {
            self::assertTrue($database->dialect()->isTaken($error));
        }

        self::assertFalse($database->inTransaction());
        self::assertSame([['title' => 'kept']], $database->select('SELECT title FROM notes'));
    }

    /**
     * The work hides the error, and what it wrote before is gone: the transaction must not end as if it were kept.
     */
    public function testATransactionThatLostItsConnectionIsNeverSaidToBeKept(): void
    {
        $database = self::open();

        $this->expectExceptionObject(PostgresError::lost('The connection is closed.'));

        $database->transaction(static fn(Database $open): mixed => self::stateOf($open, 'COPY pg_class TO STDOUT'));
    }

    public function testANumberIsZeroWithoutARow(): void
    {
        $driver = new PostgresDriver(PostgresLink::open(ServerAddress::settings()), 5);

        self::assertSame(7, $driver->number('SELECT 7'));
        self::assertSame(0, $driver->number('SELECT 7 WHERE false'));
    }

    public function testATransactionThatFailedIsStillOpen(): void
    {
        $database = self::open();
        $database->runScript('BEGIN');
        self::stateOf($database, 'SELECT 1 / 0');

        self::assertTrue($database->inTransaction());
        self::assertSame('25P02', self::stateOf($database, 'SELECT 1'));
        $database->runScript('ROLLBACK');
        self::assertFalse($database->inTransaction());
    }

    /**
     * The rest of its answer would be read as that of the next statement.
     */
    public function testAnAnswerThatIsNotReadToItsEndClosesTheLink(): void
    {
        $link = PostgresLink::open(ServerAddress::settings());
        $driver = new PostgresDriver($link, 5);

        try {
            $link->answers(static function (Connection $connection): never {
                pg_send_query($connection, 'SELECT 1');

                throw new RuntimeException('The work stopped.');
            }, 5);
        } catch (RuntimeException) {
            self::assertFalse($driver->inTransaction());
        }

        $this->expectExceptionObject(PostgresError::lost('The connection is closed.'));

        $driver->select('SELECT 2', []);
    }

    /**
     * The place of the mistake and the values follow, on lines that a log hides.
     */
    public function testAnErrorHasTheStateAndTheMessageOfTheServer(): void
    {
        try {
            self::open()->select('SELECT id FROM nowhere');
            self::fail('The table does not exist.');
        } catch (PDOException $error) {
            $place = "\nLINE 1: SELECT id FROM nowhere\n" . str_repeat(' ', 23) . '^';
            $message = 'ERROR:  relation "nowhere" does not exist' . $place;

            self::assertSame('SQLSTATE[42P01]: ' . $message, $error->getMessage());
            self::assertSame(['42P01', 7, $message], $error->errorInfo);
            self::assertSame('42P01', $error->getCode());
        }
    }

    public function testAScriptStopsAtItsFirstError(): void
    {
        $database = self::open();

        try {
            $database->runScript('CREATE TEMPORARY TABLE one (id INT); SELECT 1 / 0; SELECT 1');
            self::fail('A division by zero is refused.');
        } catch (PDOException $error) {
            self::assertSame('22012', $error->errorInfo[0] ?? null);
        }

        self::assertSame('42P01', self::stateOf($database, 'SELECT * FROM one'));
    }

    public function testCopyIsRefusedAndTheConnectionReplaced(): void
    {
        $database = self::notes();

        foreach (['COPY notes FROM STDIN', 'COPY notes TO STDOUT'] as $sql) {
            self::assertSame('0A000', self::stateOf($database, $sql));
            self::assertSame('HY000', self::stateOf($database, 'SELECT 1'));
            $database->recheck();
            self::assertSame([['one' => 1]], $database->select('SELECT 1 AS one'));
            $database->runScript('CREATE TEMPORARY TABLE notes (id INT)');
        }
    }

    public function testAScriptThatPhpWouldCutIsRefused(): void
    {
        $this->expectExceptionObject(new PostgresError('22021', 'PostgreSQL has no text with a NUL byte.'));

        self::open()->runScript("SELECT 1; \0 SELECT 1 / 0");
    }

    public function testNoticesAreNoError(): void
    {
        $database = self::open();
        $database->runScript('DROP TABLE IF EXISTS nowhere; DROP TABLE IF EXISTS nowhere');

        self::assertSame([['one' => 1]], $database->select('SELECT 1 AS one'));
    }

    /**
     * Such a statement leaves in several times, and so does its answer.
     */
    public function testALongValueGoesAndComes(): void
    {
        $long = str_repeat('é', 10_000_000);

        self::assertSame([['long' => $long]], self::open()->select('SELECT ?::text AS long', [$long]));
    }

    public function testAStatementWithTooManyValuesIsNoLostConnection(): void
    {
        $database = self::open();
        $places = implode(',', array_fill(0, 70_000, '?'));

        self::assertSame('54000', self::stateOf($database, "SELECT 1 IN ($places)", array_fill(0, 70_000, 1)));
        self::assertSame([['one' => 1]], $database->select('SELECT 1 AS one'));
    }

    /**
     * `stream_select()` watches no file whose number is above 1023: the wait is then made of pauses, not of a loop that
     * burns the processor.
     */
    public function testAProcessWithManyOpenFilesStillReads(): void
    {
        ['hard openfiles' => $most] = (array) posix_getrlimit();
        posix_setrlimit(POSIX_RLIMIT_NOFILE, 4_096, is_int($most) ? $most : POSIX_RLIMIT_INFINITY);
        $files = array_map(static fn(): mixed => fopen('/dev/null', 'r'), range(1, 1_100));
        $database = self::open();

        $database->select('SELECT 1');
        $before = self::cpu();

        self::assertSame([['done' => '']], $database->select('SELECT pg_sleep(0.5)::text AS done'));
        self::assertLessThan(0.25, self::cpu() - $before);
        self::assertCount(1_100, $files);
    }

    /**
     * The seconds of processor that this process used.
     */
    private static function cpu(): float
    {
        $usage = getrusage();
        self::assertIsArray($usage);
        $usage = array_filter($usage, is_int(...));

        return $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1_000_000;
    }

    /**
     * @param list<mixed> $values
     */
    private static function stateOf(Database $database, string $sql, array $values = []): mixed
    {
        try {
            $database->select($sql, $values);
        } catch (PDOException $error) {
            return $error->errorInfo[0] ?? null;
        }

        return null;
    }

    private static function notes(): Database
    {
        $database = self::open();
        $database->runScript('CREATE TEMPORARY TABLE notes (id SERIAL PRIMARY KEY, title TEXT)');

        return $database;
    }

    private static function open(): Database
    {
        return Database::open((string) getenv('POSTGRES_URL'), '/nowhere');
    }
}
