<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PgSql\Connection;
use PgSql\Result;
use SensitiveParameter;

/**
 * The wire to a server of PostgreSQL. It sends and reads without blocking, and waits for the server until a time that
 * the caller gives: a server that is frozen holds its worker no longer. After an answer that was not read to its end,
 * the link stays closed: the rest would be read as the answer of the next statement.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresLink
{
    /** The nanoseconds of a second. */
    private const int SECOND = 1_000_000_000;

    /** The microseconds between two looks at a socket that `stream_select()` cannot watch. */
    private const int PAUSE = 1_000;

    /** What a server answers to a `COPY`, whose rows would then follow. */
    private const array COPIES = [PGSQL_COPY_IN, PGSQL_COPY_OUT];

    private bool $isOpen = true;

    /**
     * @param resource $socket the one of the connection
     */
    private function __construct(
        private readonly Connection $connection,
        private $socket,
    ) {}

    /**
     * @param array<string, string> $settings the keywords of a connection string of PostgreSQL
     *
     * @throws PostgresError when no server takes the connection
     */
    public static function open(#[SensitiveParameter] array $settings): self
    {
        $address = implode(' ', array_map(
            static fn(string $keyword, string $value): string => $keyword . "='" . addcslashes($value, "'\\") . "'",
            array_keys($settings),
            $settings,
        ));
        [$connection, $warning] = self::heard(static fn() => pg_connect($address, PGSQL_CONNECT_FORCE_NEW));
        $socket = $connection === false ? false : pg_socket($connection);

        return $connection === false || $socket === false
            ? throw new PostgresError('08006', $warning)
            : new self($connection, $socket);
    }

    /**
     * What the server answers to each statement sent.
     *
     * @param Closure(Connection): (bool|int) $send
     * @param int $wait how long the whole answer may take, in seconds
     *
     * @return non-empty-list<Result>
     *
     * @throws PostgresError when no answer comes
     */
    public function answers(Closure $send, int $wait): array
    {
        if (!$this->isOpen) {
            throw PostgresError::lost('The connection is closed.');
        }

        $deadline = hrtime(true) + $wait * self::SECOND;
        [$results] = PostgresExit::during($this, fn(): array => self::heard(function () use ($send, $deadline): array {
            $this->send($send, $deadline);

            return $this->read($deadline);
        }));

        return $results === [] ? throw $this->silence() : $results;
    }

    public function inTransaction(): bool
    {
        return $this->isOpen
            && in_array(
                pg_transaction_status($this->connection),
                [PGSQL_TRANSACTION_INTRANS, PGSQL_TRANSACTION_INERROR],
                true,
            );
    }

    /**
     * A statement too long for the socket leaves in several times. PHP hands the flag of `stream_set_blocking()` to
     * PostgreSQL as it is, which reads it the other way round: `true` asks for a connection that never blocks.
     *
     * @param Closure(Connection): (bool|int) $send
     */
    private function send(Closure $send, int $deadline): void
    {
        stream_set_blocking($this->socket, true);
        $isSent = $send($this->connection);

        while ($isSent === 0) {
            $this->wait([$this->socket], $deadline);
            $isSent = pg_flush($this->connection);
        }
    }

    /**
     * @return list<Result>
     */
    private function read(int $deadline): array
    {
        $results = [];

        while (($result = $this->next($deadline)) !== false) {
            $results[] = $result;

            if (in_array(pg_result_status($result), self::COPIES, true)) {
                throw new PostgresError('0A000', 'COPY moves rows out of the statement: use psql.');
            }
        }

        return $results;
    }

    /**
     * A connection that broke stays busy for ever: its next result tells the loss. Each notice stays in memory until
     * someone reads it.
     */
    private function next(int $deadline): Result|false
    {
        while (pg_connection_status($this->connection) === PGSQL_CONNECTION_OK
            && pg_connection_busy($this->connection)) {
            pg_last_notice($this->connection, PGSQL_NOTICE_CLEAR);
            $this->wait(null, $deadline);
        }

        pg_last_notice($this->connection, PGSQL_NOTICE_CLEAR);

        return pg_get_result($this->connection);
    }

    /**
     * Waits until the server says something, or takes more of the statement. `stream_select()` cannot watch a socket
     * whose number is above 1023, in a process that serves many clients: it is then looked at each millisecond.
     *
     * @param list<resource>|null $writable
     */
    private function wait(?array $writable, int $deadline): void
    {
        $left = $deadline - hrtime(true);

        if ($left <= 0) {
            throw PostgresError::lost('The server did not answer in time.');
        }

        $readable = [$this->socket];
        $broken = null;
        $seconds = intdiv($left, self::SECOND);

        if (stream_select($readable, $writable, $broken, $seconds, intdiv($left % self::SECOND, 1_000)) === false) {
            usleep(self::PAUSE);
        }
    }

    /**
     * The socket goes first: PostgreSQL would wait for the end of the answer before it closes the connection, and for
     * ever for that of a `COPY`. PHP warns when there was none.
     */
    public function close(): void
    {
        $socket = socket_import_stream($this->socket);

        if ($socket !== false) {
            socket_shutdown($socket);
        }

        $this->isOpen = false;
        self::heard(fn(): bool => pg_end_copy($this->connection));
        pg_close($this->connection);
    }

    /**
     * Nothing was sent: the connection was lost before, or PostgreSQL refused the statement, as one with more values
     * than it can number.
     */
    private function silence(): PostgresError
    {
        $message = pg_last_error($this->connection);

        return pg_connection_status($this->connection) === PGSQL_CONNECTION_OK
            ? new PostgresError('54000', $message)
            : PostgresError::lost($message);
    }

    /**
     * What the work gives, and the last warning that PHP raised meanwhile.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return array{R, string}
     */
    private static function heard(Closure $work): array
    {
        $warning = '';
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            return [$work(), $warning];
        } finally {
            restore_error_handler();
        }
    }
}
