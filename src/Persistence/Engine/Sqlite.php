<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use InvalidArgumentException;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Backup\SqliteBackup;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\PageCursor;
use Orbel\Persistence\Statement;
use Override;
use PDO;
use Pdo\Sqlite as Driver;
use PDOException;

/** @internal */
final readonly class Sqlite implements Engine
{
    private const int BUSY = 5;

    private const int LOCKED = 6;

    private const int CONSTRAINT = 19;

    public function __construct(private string $file) {}

    #[Override]
    public function name(): string
    {
        return 'sqlite';
    }

    /** SQLite has no such limit: only the one of the whole request stops it. */
    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        return $this;
    }

    /** Creating the file here would hide a wrong address, and answer with an empty database. */
    #[Override]
    public function open(): PDO
    {
        if (!is_file($this->file)) {
            throw new InvalidArgumentException(
                "The file \"{$this->file}\" does not exist. "
                . 'Correct the address of the database, or create an empty file (L6).',
            );
        }

        $pdo = new PDO("sqlite:{$this->file}", options: [
            PDO::ATTR_TIMEOUT => 5,
            Driver::ATTR_OPEN_FLAGS => Driver::OPEN_READWRITE,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = FULL');
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    #[Override]
    public function begin(Isolation $isolation): array
    {
        return $isolation === Isolation::RepeatableRead
            ? ['PRAGMA query_only = ON', 'BEGIN']
            : ['PRAGMA query_only = OFF', 'BEGIN IMMEDIATE'];
    }

    #[Override]
    public function read(PDO $pdo, Closure $work): mixed
    {
        $pdo->exec('PRAGMA query_only = ON');

        return $work();
    }

    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        return $last->comparison($column, $side);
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
    public function unsafeReason(PDO $pdo): string
    {
        return '';
    }

    /** A file has no accounts. */
    #[Override]
    public function canDropTables(PDO $pdo): bool
    {
        return false;
    }

    #[Override]
    public function migrate(PDO $pdo, Closure $work): void
    {
        $pdo->exec('PRAGMA query_only = OFF');
        $pdo->exec('BEGIN IMMEDIATE');
        $work();
        $pdo->exec('COMMIT');
    }

    /** The migrations are already in one transaction. */
    #[Override]
    public function together(PDO $pdo, Closure $work): void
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

    #[Override]
    public function failure(PDOException $error): Failure
    {
        if (str_contains($error->getMessage(), 'no such table')) {
            return Failure::MissingTable;
        }

        return match ($error->errorInfo[1] ?? 0) {
            self::BUSY, self::LOCKED => Failure::LockTimeout,
            self::CONSTRAINT => str_contains($error->getMessage(), 'UNIQUE') ? Failure::Duplicate : Failure::Other,
            default => Failure::Other,
        };
    }

    /** SQLite names the columns, `loans.book_id, loans.day`: the key is the one that holds them. */
    #[Override]
    public function key(PDO $pdo, PDOException $error): string
    {
        if (preg_match("/: index '(\w+)'/", $error->getMessage(), $named) === 1) {
            return $named[1];
        }

        preg_match_all('/(\w+)\.(\w+)(?:, |$)/', $error->getMessage(), $found);
        $find = $pdo->prepare(<<<'SQL'
            SELECT k.name FROM pragma_index_list(?) k
            WHERE k."unique" = 1 AND (SELECT group_concat(c.name, ',') FROM pragma_index_info(k.name) c) = ?
            SQL);
        $find->execute([$found[1][0] ?? '', implode(',', $found[2])]);
        $key = $find->fetchColumn();

        return is_string($key) ? $key : '';
    }
}
