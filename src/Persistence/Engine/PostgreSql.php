<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Backup\PostgreSqlBackup;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\PageCursor;
use Orbel\Persistence\Statement;
use Override;
use PDO;
use Pdo\Pgsql as Driver;
use PDOException;

/** @internal */
final readonly class PostgreSql implements Engine
{
    /** A server such as PgBouncer gives another session to each transaction, so each one says it again (P18). */
    private const string LIMITS = <<<'SQL'
        ; SET LOCAL timezone = 'UTC'; SET LOCAL datestyle = 'ISO, YMD'; SET LOCAL synchronous_commit = on;
        SET LOCAL lock_timeout = 5000
        SQL;

    /** A machine that no longer answers is noticed. */
    private const string ALIVE = 'keepalives_idle=5;keepalives_interval=3;keepalives_count=2;tcp_user_timeout=12000';

    /** In seconds: longer than a route that asks for nothing. */
    private const int LONGEST_SILENCE = 40;

    private const int OLDEST = 160_000;

    /** They speak as PostgreSQL does, and do not keep all its promises (D11). */
    private const array OTHERS = ['CockroachDB', '-YB-'];

    public function __construct(private DatabaseUrl $address, private int $seconds = self::STATEMENT_SECONDS) {}

    #[Override]
    public function name(): string
    {
        return 'postgresql';
    }

    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        return new self($this->address, $seconds);
    }

    #[Override]
    public function open(): PDO
    {
        $encryption = $this->address->isPrivate ? 'sslmode=prefer' : 'sslmode=verify-full;sslrootcert=system';
        $dsn = "host={$this->address->host};port={$this->address->port};dbname={$this->address->name}";

        return new PDO(
            "pgsql:{$dsn};{$encryption};" . self::ALIVE,
            $this->address->credentials->user,
            $this->address->credentials->password,
            [PDO::ATTR_TIMEOUT => 2, Driver::ATTR_DISABLE_PREPARES => true],
        );
    }

    #[Override]
    public function begin(Isolation $isolation): array
    {
        return [match ($isolation) {
            Isolation::ReadCommitted => 'BEGIN ISOLATION LEVEL READ COMMITTED READ WRITE',
            Isolation::Serializable => 'BEGIN ISOLATION LEVEL SERIALIZABLE READ WRITE',
            Isolation::RepeatableRead => 'BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY',
        } . $this->limits()];
    }

    private function limits(): string
    {
        $idle = max(self::LONGEST_SILENCE, $this->seconds) * 1_000;

        return self::LIMITS . '; SET LOCAL statement_timeout = ' . $this->seconds * 1_000
            . "; SET LOCAL idle_in_transaction_session_timeout = {$idle}";
    }

    #[Override]
    public function read(PDO $pdo, Closure $work): mixed
    {
        $pdo->exec('BEGIN ISOLATION LEVEL READ COMMITTED READ ONLY' . $this->limits());

        try {
            return $work();
        } finally {
            $pdo->exec('COMMIT');
        }
    }

    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        return $last->comparison($column, $side);
    }

    /** `NO KEY`: a line of another table can still point to this one. */
    #[Override]
    public function forUpdate(): string
    {
        return ' FOR NO KEY UPDATE';
    }

    #[Override]
    public function forUpdateSkipLocked(): string
    {
        return ' FOR UPDATE SKIP LOCKED';
    }

    #[Override]
    public function insertOrIgnore(string $insert): string
    {
        return "{$insert} ON CONFLICT DO NOTHING";
    }

    #[Override]
    public function unsafeReason(PDO $pdo): string
    {
        $name = ScalarQuery::value($pdo, 'SELECT version()');
        $version = (int) ScalarQuery::value($pdo, 'SHOW server_version_num');
        $syncs = ScalarQuery::value($pdo, 'SHOW fsync');
        $isAnother = array_any(self::OTHERS, static fn(string $other): bool => str_contains($name, $other));

        return match (true) {
            $isAnother => 'it is not PostgreSQL itself (D11)',
            $version < self::OLDEST => 'it is older than PostgreSQL 16 (D11)',
            $syncs !== 'on' => 'fsync is off, so it can lose what it said it stored (D8)',
            default => '',
        };
    }

    /** The owner of a table or of its schema can delete it, and nobody else, except a superuser. */
    #[Override]
    public function canDropTables(PDO $pdo): bool
    {
        return ScalarQuery::value($pdo, <<<'SQL'
            SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind IN ('r', 'p') AND n.nspname = current_schema()
              AND (pg_has_role(c.relowner, 'USAGE') OR pg_has_role(n.nspowner, 'USAGE'))
            SQL) !== '0';
    }

    #[Override]
    public function migrate(PDO $pdo, Closure $work): void
    {
        $pdo->exec('BEGIN READ WRITE' . $this->limits());
        // The lock ends with the transaction, on any server.
        $pdo->exec("SET LOCAL lock_timeout = '1h'");
        $pdo->query("SELECT pg_advisory_xact_lock(hashtext('orbel migrations'))");
        $pdo->exec('SET LOCAL lock_timeout = 5000');
        $work();
        $pdo->exec('COMMIT');
    }

    /** The migrations are already in one transaction. */
    #[Override]
    public function together(PDO $pdo, Closure $work): void
    {
        $work();
    }

    /** The order of a text would depend on how the database was made: here it is the same as in the two others. */
    #[Override]
    public function steps(string $migration): array
    {
        return [(string) preg_replace('/(?<!\bAS )\b(VARCHAR\(\d+\)|TEXT)(?=[\s,;)])/', '$1 COLLATE "C"', $migration)];
    }

    #[Override]
    public function backup(): Backup
    {
        return new PostgreSqlBackup($this, $this->address);
    }

    #[Override]
    public function failure(PDOException $error): Failure
    {
        return match ((string) $error->getCode()) {
            '23505' => Failure::Duplicate,
            '42P01' => Failure::MissingTable,
            '40001', '40P01' => Failure::Deadlock,
            '22007', '22008', '22P02', '22003' => Failure::WrongValue,
            '55P03' => Failure::LockTimeout,
            '7', 'HY000', '08006', '08003', '08001', '57P01', '57P02', '57P03', '25P03' => Failure::ConnectionLost,
            default => Failure::Other,
        };
    }

    #[Override]
    public function key(PDO $pdo, PDOException $error): string
    {
        return preg_match('/unique constraint "(\w+)"/', $error->getMessage(), $found) === 1 ? $found[1] : '';
    }
}
