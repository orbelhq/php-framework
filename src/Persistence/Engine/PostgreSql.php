<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use Orbel\Persistence\Backup\Backup;
use Orbel\Persistence\Backup\PostgreSqlBackup;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Persistence\Statement\Statement;
use Override;

/** @internal */
final readonly class PostgreSql implements Engine
{
    /**
     * A server such as PgBouncer gives another session to each transaction, so each one says it again (P18).
     * On Windows, PostgreSQL cannot look whether somebody still waits for its answer.
     */
    private const string LIMITS = <<<'SQL'
        ; SET LOCAL timezone = 'UTC'; SET LOCAL datestyle = 'ISO, YMD'; SET LOCAL synchronous_commit = on;
        SET LOCAL lock_timeout = 5000;
        SELECT set_config('client_connection_check_interval', '500', true) WHERE version() !~ 'windows|Visual C|mingw'
        SQL;

    /** A machine that no longer answers is noticed. */
    private const array ALIVE = [
        'connect_timeout' => '2',
        'keepalives_idle' => '5',
        'keepalives_interval' => '3',
        'keepalives_count' => '2',
        'tcp_user_timeout' => '12000',
    ];

    private const array USUAL = ['sslmode' => 'prefer'];

    private const array ENCRYPTED = ['sslmode' => 'verify-full', 'sslrootcert' => 'system'];

    /** So that PostgreSQL itself ends a statement, before PHP stops listening to it. */
    private const int MARGIN = 2;

    /** In seconds: longer than a route or a job that asks for nothing. */
    private const int LONGEST_SILENCE = 70;

    private const int OLDEST = 160_000;

    private const string NOT_READY = '/starting up|shutting down|recovery mode|not yet accepting|too many'
        . '|slots are|terminating connection/';

    /** They speak as PostgreSQL does, and do not keep all its promises (D11). */
    private const array OTHERS = ['CockroachDB', '-YB-'];

    public function __construct(private DatabaseUrl $address, private int $seconds = self::STATEMENT_SECONDS) {}

    #[Override]
    public function name(): string
    {
        return 'postgresql';
    }

    #[Override]
    public function hasOneWriter(): bool
    {
        return false;
    }

    #[Override]
    public function withStatementLimit(int $seconds): self
    {
        return new self($this->address, $seconds);
    }

    #[Override]
    public function open(): OpenConnection
    {
        return PgsqlConnection::open([
            'host' => $this->address->host,
            'port' => (string) $this->address->port,
            'dbname' => $this->address->name,
            'user' => $this->address->credentials->user,
            'password' => $this->address->credentials->password,
            ...($this->address->isPrivate ? self::USUAL : self::ENCRYPTED),
            ...self::ALIVE,
        ], $this->seconds + self::MARGIN);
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

    /** What a project checks at the end lasts: once it began, it ends, even when nobody waits for its answer. */
    #[Override]
    public function commit(): string
    {
        return 'SET LOCAL client_connection_check_interval = 0; COMMIT';
    }

    #[Override]
    public function read(OpenConnection $server, Closure $work): mixed
    {
        $server->run('BEGIN ISOLATION LEVEL READ COMMITTED READ ONLY' . $this->limits());

        try {
            return $work();
        } finally {
            $server->run('COMMIT');
        }
    }

    #[Override]
    public function after(string $column, string $side, PageCursor $last): Statement
    {
        return $last->comparison($column, $side);
    }

    #[Override]
    public function currentTime(): string
    {
        return 'clock_timestamp()';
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
    public function unsafeReason(OpenConnection $server): string
    {
        $name = ScalarQuery::value($server, 'SELECT version()');
        $version = (int) ScalarQuery::value($server, 'SHOW server_version_num');
        $syncs = ScalarQuery::value($server, 'SHOW fsync');
        $isAnother = array_any(self::OTHERS, static fn(string $other): bool => str_contains($name, $other));

        return match (true) {
            $isAnother => 'it is not PostgreSQL itself (D11)',
            $version < self::OLDEST => 'it is older than PostgreSQL 16 (D11)',
            $syncs !== 'on' => 'fsync is off, so it can lose what it said it stored (D8)',
            default => '',
        };
    }

    #[Override]
    public function tableNames(): string
    {
        return 'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = current_schema()';
    }

    /** The owner of a table or of its schema can delete it, and nobody else, except a superuser. */
    #[Override]
    public function canDropTables(OpenConnection $server): bool
    {
        return ScalarQuery::value($server, <<<'SQL'
            SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE c.relkind IN ('r', 'p') AND n.nspname = current_schema()
              AND (pg_has_role(c.relowner, 'USAGE') OR pg_has_role(n.nspowner, 'USAGE'))
            SQL) !== '0';
    }

    #[Override]
    public function migrate(OpenConnection $server, Closure $work): void
    {
        $server->run('BEGIN READ WRITE' . $this->limits());
        // The lock ends with the transaction, on any server.
        $server->run("SET LOCAL lock_timeout = '1h'");
        $server->run("SELECT pg_advisory_xact_lock(hashtext('orbel migrations'))");
        $server->run('SET LOCAL lock_timeout = 5000');
        $work();
        $server->run('COMMIT');
    }

    /** The migrations are already in one transaction. */
    #[Override]
    public function together(OpenConnection $server, Closure $work): void
    {
        $work();
    }

    /** The order of a text would depend on how the database was made: here it is the same as in the two others. */
    #[Override]
    public function steps(string $migration): array
    {
        return [new MigrationText($migration)->sortedByBytes()->sql];
    }

    #[Override]
    public function backup(): Backup
    {
        return new PostgreSqlBackup($this, $this->address);
    }

    /** `FATAL` begins what the server itself says, and PHP does not give the state of a connection that failed. */
    #[Override]
    public function isTemporary(SqlError $error): bool
    {
        $isAnswer = str_contains($error->sentence, 'FATAL:') && preg_match(self::NOT_READY, $error->sentence) !== 1;

        return $this->failure($error) === Failure::ConnectionLost && !$isAnswer && !$error->isAboutEncryption();
    }

    #[Override]
    public function failure(SqlError $error): Failure
    {
        return match ($error->state) {
            '23505' => Failure::Duplicate,
            '42P01' => Failure::MissingTable,
            '40001', '40P01' => Failure::Deadlock,
            '22003', '22007', '22008', '22009', '22023', '22P02' => Failure::WrongValue,
            '55P03' => Failure::LockTimeout,
            '08006', '08003', '08001', '57P01', '57P02', '57P03', '25P03' => Failure::ConnectionLost,
            default => Failure::Other,
        };
    }

    #[Override]
    public function key(OpenConnection $server, SqlError $error): string
    {
        return $error->constraint;
    }
}
