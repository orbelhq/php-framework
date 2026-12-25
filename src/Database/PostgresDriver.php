<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Override;
use PgSql\Connection;
use PgSql\Result;

/**
 * PostgreSQL through the extension `pgsql` of PHP: PDO has no limit of time on the answer of a server.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresDriver implements Driver
{
    /**
     * @param int $wait how long an answer may take, in seconds
     */
    public function __construct(private readonly PostgresLink $link, private int $wait) {}

    #[Override]
    public function name(): string
    {
        return Dialect::Postgres->value;
    }

    #[Override]
    public function select(string $sql, array $values): array
    {
        return PostgresRows::of($this->execute($sql, $values));
    }

    #[Override]
    public function run(string $sql, array $values): int
    {
        return pg_affected_rows($this->execute($sql, $values));
    }

    #[Override]
    public function runScript(string $sql): void
    {
        $script = PostgresValues::whole($sql);
        $this->answers(static fn(Connection $connection): bool|int => pg_send_query($connection, $script));
    }

    #[Override]
    public function number(string $sql): int
    {
        return (int) (pg_fetch_row($this->execute($sql, []))[0] ?? 0);
    }

    #[Override]
    public function lastId(): int
    {
        return $this->number('SELECT LASTVAL()');
    }

    #[Override]
    public function begin(): void
    {
        $this->runScript('BEGIN');
    }

    #[Override]
    public function commit(): void
    {
        $this->runScript('COMMIT');
    }

    #[Override]
    public function rollBack(): void
    {
        $this->runScript('ROLLBACK');
    }

    #[Override]
    public function inTransaction(): bool
    {
        return $this->link->inTransaction();
    }

    #[Override]
    public function limit(int $seconds, int $wait): void
    {
        $this->wait = $wait;
        $this->runScript((string) Dialect::Postgres->limit($seconds));
    }

    /**
     * The values travel apart from the statement, which is a single one.
     *
     * @param array<array-key, mixed> $values
     */
    private function execute(string $sql, array $values): Result
    {
        [$sql, $values] = PostgresValues::numbered($sql, $values);

        return $this->answers(
            static fn(Connection $connection): bool|int => pg_send_query_params($connection, $sql, $values),
        )[0];
    }

    /**
     * @param Closure(Connection): (bool|int) $send
     *
     * @return non-empty-list<Result>
     */
    private function answers(Closure $send): array
    {
        $results = $this->link->answers($send, $this->wait);

        foreach ($results as $result) {
            $message = rtrim((string) pg_result_error($result));

            if ($message !== '') {
                $state = pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);

                throw is_string($state) ? new PostgresError($state, $message) : PostgresError::lost($message);
            }
        }

        return $results;
    }
}
