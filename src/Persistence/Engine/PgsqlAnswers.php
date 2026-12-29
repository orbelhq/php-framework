<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use PgSql\Connection as Link;
use PgSql\Result as Answer;
use Socket;
use Throwable;

/**
 * PHP returns only once a statement is sent whole: `tcp_user_timeout` ends a sending that is blocked.
 *
 * @internal
 */
final readonly class PgsqlAnswers
{
    /** In microseconds. */
    private const int LONGEST_PAUSE = 5_000;

    public function __construct(private Link $link, private int $seconds) {}

    /** @return Answer the last one, when several statements follow each other */
    public function read(bool|int $isSent): Answer
    {
        try {
            $answers = $this->all();
        } catch (Throwable $error) {
            $this->abandon();

            throw $error;
        }

        // PHP keeps each notice of the database until the connection ends.
        pg_last_notice($this->link, PGSQL_NOTICE_CLEAR);
        array_walk($answers, self::refuseError(...));

        return $isSent === false || $answers === [] ? throw $this->notSent() : array_last($answers);
    }

    /** Without this, PHP waits for the rest of the answers when it closes the connection. */
    public function abandon(): void
    {
        $socket = $this->socket();

        if ($socket !== null) {
            socket_shutdown($socket);
        }

        do {
            $isOpen = pg_consume_input($this->link);
        } while ($isOpen);
    }

    /** @return list<Answer> */
    private function all(): array
    {
        $end = hrtime(true) + $this->seconds * 1_000_000_000;
        $answers = [];

        for ($answer = $this->next($end); $answer !== false; $answer = $this->next($end)) {
            $answers[] = $answer;
        }

        return $answers;
    }

    private function next(int $end): Answer|false
    {
        $this->wait($end);
        $answer = pg_get_result($this->link);

        // Until the copy ends, the library gives this same answer without an end.
        match ($answer === false ? PGSQL_EMPTY_QUERY : pg_result_status($answer)) {
            PGSQL_COPY_IN => pg_put_copy_end($this->link, 'A statement sends no lines'),
            PGSQL_COPY_OUT => throw new SqlError(SqlError::NOT_SUPPORTED, 'COPY sends its lines to nobody'),
            default => null,
        };

        return $answer;
    }

    /**
     * `stream_select` refuses a process with 1,024 files open, and `pg_socket_poll` ignores its limit since libpq 17.
     * So it looks again after a tenth of the time that passed since the last byte.
     */
    private function wait(int $end): void
    {
        $lastByte = hrtime(true);

        while (pg_connection_busy($this->link)) {
            $now = hrtime(true);

            if ($this->hasMore()) {
                $lastByte = $now;
            } elseif ($now >= $end) {
                throw new SqlError(SqlError::CONNECTION_FAILURE, "It did not answer in {$this->seconds} seconds");
            } else {
                usleep(min(intdiv($now - $lastByte, 10_000), self::LONGEST_PAUSE));
            }
        }
    }

    private function hasMore(): bool
    {
        $socket = $this->socket();

        return $socket !== null && socket_recv($socket, $byte, 1, MSG_PEEK | MSG_DONTWAIT) === 1;
    }

    private function socket(): ?Socket
    {
        // PHP warns about the socket of a connection that is lost.
        $isOpen = pg_connection_status($this->link) === PGSQL_CONNECTION_OK;
        $stream = $isOpen ? pg_socket($this->link) : false;
        $socket = $stream === false ? false : socket_import_stream($stream);

        return $socket === false ? null : $socket;
    }

    private function notSent(): SqlError
    {
        $isOpen = pg_connection_status($this->link) === PGSQL_CONNECTION_OK;
        $state = $isOpen ? SqlError::LIMIT_EXCEEDED : SqlError::CONNECTION_FAILURE;

        return new SqlError($state, pg_last_error($this->link));
    }

    private static function refuseError(Answer $answer): void
    {
        $sentence = (string) pg_result_error($answer);

        if ($sentence !== '') {
            // The library itself speaks when the connection ends, and gives no state.
            $state = pg_result_error_field($answer, PGSQL_DIAG_SQLSTATE);
            $constraint = (string) pg_result_error_field($answer, PGSQL_DIAG_CONSTRAINT_NAME);

            throw new SqlError(is_string($state) ? $state : SqlError::CONNECTION_FAILURE, $sentence, 0, $constraint);
        }
    }
}
