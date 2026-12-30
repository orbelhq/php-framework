<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Observability\Metric;
use Orbel\Observability\Metrics;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Engine\ScalarQuery;
use Orbel\Persistence\Engine\SqlError;
use Override;
use Throwable;

/** @internal */
final class Connection implements Source
{
    /** A connection that the database closed while it waited says so at once. */
    private const int AT_ONCE = 1_000_000_000;

    /** A change of a large table takes hours. */
    private const int MIGRATION_SECONDS = 86_400;

    public private(set) Engine $engine;

    private readonly ThreadConnection $held;

    public function __construct(private readonly Engine $usual, private readonly Metrics $metrics)
    {
        $this->engine = $usual;
        $this->held = new ThreadConnection($metrics);
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function withStatementLimit(int $seconds, Closure $work): mixed
    {
        if ($seconds === Engine::STATEMENT_SECONDS) {
            return $work();
        }

        $engine = $this->usual->withStatementLimit($seconds);

        if ($engine === $this->usual) {
            return $work();
        }

        // MySQL takes its limit when it opens.
        $this->replaceEngine($engine);

        try {
            return $work();
        } finally {
            $this->replaceEngine($this->usual);
        }
    }

    private function replaceEngine(Engine $engine): void
    {
        $this->engine = $engine;
        $this->held->close();
    }

    #[Override]
    public function rows(Statement $statement): array
    {
        return array_map(static fn(array $row): Row => new Row($row), $this->result($statement)->rows);
    }

    /** @return list<Row> what a read finds outside of a transaction */
    public function read(Statement $statement): array
    {
        $rows = fn(): array => $this->rows($statement);
        $read = fn(OpenConnection $server): array => $this->engine->read($server, $rows);

        return $this->withReconnection(fn(): array => $this->withDatabaseErrors($statement->sql, $read));
    }

    /** @return int how many lines it found */
    public function execute(Statement $statement): int
    {
        return $this->result($statement)->count;
    }

    /**
     * The database can close a connection that waits: a new one does the work again. Never inside a transaction,
     * because what it had begun is lost, and never after a long silence, because it would last twice as long.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function withReconnection(Closure $work): mixed
    {
        $wasOpen = $this->held->server !== null;
        $start = hrtime(true);

        try {
            return $work();
        } catch (DatabaseError $error) {
            $wasClosed = $wasOpen && $error->failure === Failure::ConnectionLost;

            return $wasClosed && hrtime(true) - $start < self::AT_ONCE ? $work() : throw $error;
        }
    }

    public function currentTime(): DateTimeImmutable
    {
        $sql = "SELECT {$this->engine->currentTime()}";
        $read = static fn(OpenConnection $server): string => ScalarQuery::value($server, $sql);

        return new DateTimeImmutable($this->timed($sql, $read), new DateTimeZone('UTC'));
    }

    public function begin(Isolation $isolation): void
    {
        $statements = $this->engine->begin($isolation);
        $begin = fn() => array_map($this->script(...), $statements);

        $this->withReconnection(fn() => $this->withDatabaseErrors('BEGIN', $begin));
        $this->held->beginTransaction();
    }

    public function commit(): void
    {
        $this->script('COMMIT');
        $this->held->endTransaction();
    }

    public function script(string $sql): void
    {
        $this->timed($sql, static fn(OpenConnection $server) => $server->run($sql));
    }

    public function refuseUnsafeServer(): void
    {
        $danger = $this->withDatabaseErrors('SELECT version()', $this->engine->unsafeReason(...));

        if ($danger !== '') {
            throw new LogicException("This database cannot be used: {$danger}.");
        }
    }

    public function canDropTables(): bool
    {
        return $this->withDatabaseErrors('the rights of the account', $this->engine->canDropTables(...));
    }

    /** @param Closure(): void $work */
    public function migrate(Closure $work): void
    {
        $this->withStatementLimit(self::MIGRATION_SECONDS, fn() => $this->migrateNow($work));
    }

    /** @param Closure(): void $work */
    private function migrateNow(Closure $work): void
    {
        try {
            $migrate = fn(OpenConnection $server) => $this->engine->migrate($server, $work);
            $this->withDatabaseErrors('the migrations', $migrate);
        } catch (Throwable $failure) {
            $this->rollBack();

            throw $failure;
        }
    }

    /** @param Closure(): void $work */
    public function together(Closure $work): void
    {
        $together = fn(OpenConnection $server) => $this->engine->together($server, $work);
        $this->withDatabaseErrors('the migrations', $together);
    }

    /** A connection that cannot undo is closed: the database then undoes what it had begun. */
    public function rollBack(): void
    {
        try {
            $this->held->server?->run('ROLLBACK');
        } catch (SqlError) {
            $this->held->close();
        } finally {
            $this->held->endTransaction();
        }
    }

    public function close(): void
    {
        $this->held->endTransaction();
        $this->held->close();
    }

    /** For a request that stops in the middle of a statement. */
    public function stopWaiting(): void
    {
        $this->held->server?->stopWaiting();
        $this->close();
    }

    private function result(Statement $statement): Result
    {
        return $this->timed($statement->sql, static fn(OpenConnection $server): Result => $server->query($statement));
    }

    /**
     * @template T
     * @param Closure(OpenConnection): T $work
     * @return T
     */
    private function timed(string $sql, Closure $work): mixed
    {
        return $this->withDatabaseErrors($sql, function (OpenConnection $server) use ($sql, $work): mixed {
            $start = hrtime(true);

            try {
                return $work($server);
            } finally {
                $this->measure($sql, $start);
            }
        });
    }

    private function measure(string $sql, int $start): void
    {
        $labels = [$this->engine->name(), StatementName::of($sql)];
        $this->metrics->observe(Metric::StatementDuration, (hrtime(true) - $start) / 1e9, $labels);
        SlowStatement::notice($sql, $start);
    }

    /**
     * @template T
     * @param Closure(OpenConnection): T $work
     * @return T
     */
    private function withDatabaseErrors(string $sql, Closure $work): mixed
    {
        $server = $this->held->take($this->open(...));

        try {
            return $work($server);
        } catch (SqlError $error) {
            throw $this->explain($error, $sql);
        } finally {
            $this->held->giveBack();
        }
    }

    private function open(): OpenConnection
    {
        try {
            return $this->engine->open();
        } catch (SqlError $error) {
            // It quotes the address and never what a person sent, because nothing is sent yet.
            throw new DatabaseError(Failure::ConnectionLost, $error, $error->sentence);
        }
    }

    private function explain(SqlError $error, string $sql): DatabaseError
    {
        $failure = $this->engine->failure($error);

        if ($failure === Failure::ConnectionLost) {
            $this->held->close();
        }

        $key = $failure === Failure::Duplicate && $this->held->server !== null
            ? $this->engine->key($this->held->server, $error)
            : '';

        return new DatabaseError($failure, $error, $sql, $key);
    }
}
