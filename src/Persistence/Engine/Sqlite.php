<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use InvalidArgumentException;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Backup\SqliteBackup;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Persistence\Statement\Statement;
use Override;
use PDO;
use Pdo\Sqlite as Driver;

/** @internal */
final readonly class Sqlite implements Engine
{
    private const int BUSY = 5;

    private const int LOCKED = 6;

    private const int CONSTRAINT = 19;

    private const int MILLISECONDS_TO_WAIT = 5_000;

    private const int LONGEST_PAUSE = 10_000;

    /** @param string $setting the one that gave this file */
    public function __construct(private string $file, private string $setting) {}

    #[Override]
    public function name(): string
    {
        return 'sqlite';
    }

    #[Override]
    public function hasOneWriter(): bool
    {
        return true;
    }

    /** SQLite has no such limit: only the one of the whole request stops it. */
    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        return $this;
    }

    /** Creating the file here would hide a wrong address, and answer with an empty database. */
    #[Override]
    public function open(): OpenConnection
    {
        if (!is_file($this->file)) {
            throw new InvalidArgumentException(
                "{$this->setting} names a file that does not exist. Write its path from the folder of the project, "
                . 'such as sqlite:data/app.db, or create this file, empty (L6).',
            );
        }

        $server = PdoConnection::open(fn(): PDO => new PDO("sqlite:{$this->file}", options: [
            PDO::ATTR_TIMEOUT => 0,
            Driver::ATTR_OPEN_FLAGS => Driver::OPEN_READWRITE,
        ]));
        self::useWriteAheadLog($server);
        $server->run('PRAGMA busy_timeout = ' . self::MILLISECONDS_TO_WAIT);
        $server->run('PRAGMA synchronous = FULL');
        $server->run('PRAGMA foreign_keys = ON');

        return $server;
    }

    /** SQLite refuses at once, without its usual wait, when another program writes while the journal changes. */
    private static function useWriteAheadLog(OpenConnection $server): void
    {
        $end = hrtime(true) + self::MILLISECONDS_TO_WAIT * 1_000_000;

        while (true) {
            try {
                $server->run('PRAGMA journal_mode = WAL');

                return;
            } catch (SqlError $error) {
                self::pauseUntil($end, $error);
            }
        }
    }

    /** @throws SqlError after this time, or when nobody is in the way */
    private static function pauseUntil(int $end, SqlError $error): void
    {
        if ($error->number !== self::BUSY || hrtime(true) > $end) {
            throw $error;
        }

        usleep(random_int(1, self::LONGEST_PAUSE));
    }

    #[Override]
    public function begin(Isolation $isolation): array
    {
        return $isolation === Isolation::RepeatableRead
            ? ['PRAGMA query_only = ON', 'BEGIN']
            : ['PRAGMA query_only = OFF', 'BEGIN IMMEDIATE'];
    }

    #[Override]
    public function commit(): string
    {
        return 'COMMIT';
    }

    #[Override]
    public function read(OpenConnection $server, Closure $work): mixed
    {
        $server->run('PRAGMA query_only = ON');

        return $work();
    }

    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        return $last->comparison($column, $side);
    }

    #[Override]
    public function currentTime(): string
    {
        return "strftime('%Y-%m-%d %H:%M:%f', 'now')";
    }

    /** A transaction that writes is already alone. */
    #[Override]
    public function forUpdate(): string
    {
        return '';
    }

    #[Override]
    public function forUpdateSkipLocked(): string
    {
        return '';
    }

    #[Override]
    public function insertOrIgnore(string $insert): string
    {
        return "{$insert} ON CONFLICT DO NOTHING";
    }

    #[Override]
    public function unsupportedReason(OpenConnection $server): string
    {
        return '';
    }

    #[Override]
    public function unsafeReason(OpenConnection $server): string
    {
        return '';
    }

    #[Override]
    public function tableNames(): string
    {
        return "SELECT name FROM sqlite_master WHERE type = 'table'";
    }

    /** A file has no accounts. */
    #[Override]
    public function canDropTables(OpenConnection $server): bool
    {
        return false;
    }

    #[Override]
    public function migrate(OpenConnection $server, Closure $work): void
    {
        $server->run('PRAGMA query_only = OFF');
        $server->run('BEGIN IMMEDIATE');
        $work();
        $server->run('COMMIT');
    }

    /** The migrations are already in one transaction. */
    #[Override]
    public function together(OpenConnection $server, Closure $work): void
    {
        $work();
    }

    #[Override]
    public function steps(string $migration): array
    {
        return [$migration];
    }

    #[Override]
    public function backup(): Backup
    {
        return new SqliteBackup($this->file);
    }

    /** A file always answers. */
    #[Override]
    public function isTemporary(SqlError $error): bool
    {
        return false;
    }

    #[Override]
    public function failure(SqlError $error): Failure
    {
        if (str_contains($error->sentence, 'no such table')) {
            return Failure::MissingTable;
        }

        return match ($error->number) {
            self::BUSY, self::LOCKED => Failure::LockTimeout,
            self::CONSTRAINT => str_contains($error->sentence, 'UNIQUE') ? Failure::Duplicate : Failure::Other,
            default => Failure::Other,
        };
    }

    /** SQLite names the columns, `loans.book_id, loans.day`: the key is the one that holds them. */
    #[Override]
    public function key(OpenConnection $server, SqlError $error): string
    {
        if (preg_match("/: index '(\w+)'/", $error->sentence, $named) === 1) {
            return $named[1];
        }

        preg_match_all('/(\w+)\.(\w+)(?:, |$)/', $error->sentence, $found);
        $find = Statement::of(<<<'SQL'
            SELECT k.name FROM pragma_index_list(?) k
            WHERE k."unique" = 1 AND (SELECT group_concat(c.name, ',') FROM pragma_index_info(k.name) c) = ?
            SQL, [$found[1][0] ?? '', implode(',', $found[2])]);
        $key = $server->query($find)->firstColumn()[0] ?? '';

        return is_string($key) ? $key : '';
    }
}
