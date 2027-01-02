<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use InvalidArgumentException;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Engine\Sqlite;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SqliteTest extends TestCase
{
    public function testNeverCreatesTheFileOfAWrongAddress(): void
    {
        $file = sys_get_temp_dir() . '/wrong_' . bin2hex(random_bytes(6)) . '.db';

        try {
            new Sqlite($file, 'DATABASE_REPLICA_URL')->open();
            self::fail('This file does not exist.');
        } catch (InvalidArgumentException $refusal) {
            self::assertSame(
                'DATABASE_REPLICA_URL names a file that does not exist. Write its path from the folder of the project, '
                . 'such as sqlite:data/app.db, or create this file, empty (L6).',
                $refusal->getMessage(),
            );
            self::assertFileDoesNotExist($file);
        }
    }

    public function testWaitsForAProgramThatWritesInANewFile(): void
    {
        $file = self::newFile();
        $other = self::programThatWrites($file, 'BEGIN IMMEDIATE', 200_000);

        $server = new Sqlite($file, 'DATABASE_URL')->open();
        $found = $server->query(Statement::of('SELECT journal_mode FROM pragma_journal_mode', []));

        self::assertSame([['journal_mode' => 'wal']], $found->rows);
        proc_terminate($other);
    }

    #[TestWith(['BEGIN IMMEDIATE'], 'that SQLite refuses at once')]
    #[TestWith(['BEGIN EXCLUSIVE'], 'that SQLite would wait for')]
    public function testStopsWaitingAfterFiveSeconds(string $lock): void
    {
        $file = self::newFile();
        $other = self::programThatWrites($file, $lock, 20_000_000);
        $start = hrtime(true);

        try {
            new Sqlite($file, 'DATABASE_REPLICA_URL')->open();
            self::fail('The file is still locked.');
        } catch (SqlError $refusal) {
            self::assertStringContainsString('database is locked', $refusal->sentence);
            self::assertEqualsWithDelta(5, (hrtime(true) - $start) / 1_000_000_000, 0.5);
        } finally {
            proc_terminate($other);
        }
    }

    #[TestWith(['foreign_keys', 1], 'a line never points to nothing')]
    #[TestWith(['synchronous', 2], 'what is stored survives a power cut')]
    public function testOpensWithTheSettingsThatKeepTheData(string $setting, int $value): void
    {
        $connection = TestDatabase::empty('sqlite:')->connection;

        $rows = $connection->read(Statement::of("SELECT {$setting} AS value FROM pragma_{$setting}", []));

        self::assertSame([$value], array_map(static fn(Row $row): int => $row->integer('value'), $rows));
    }

    private static function newFile(): string
    {
        return substr(TestDatabase::empty('sqlite:')->address, strlen('sqlite:'));
    }

    /** @return resource */
    private static function programThatWrites(string $file, string $lock, int $microseconds): mixed
    {
        $code = '$other = new PDO("sqlite:$argv[1]"); $other->exec("$argv[2]; CREATE TABLE names (name TEXT)");'
            . 'echo "ready"; usleep((int) $argv[3]); $other->exec("COMMIT");';
        $command = [PHP_BINARY, '-r', $code, $file, $lock, (string) $microseconds];
        $program = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        self::assertSame('ready', fread($pipes[1] ?? self::fail(), 5));

        return $program === false ? self::fail() : $program;
    }
}
