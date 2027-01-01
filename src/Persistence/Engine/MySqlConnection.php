<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\ExceptionFields;
use Orbel\Observability\Logging\LogRecord;
use Orbel\Persistence\Statement\Statement;
use Override;
use Throwable;

/**
 * MySQL limits the time of a read only: it goes on with a write that PHP does not wait for any more, and keeps its
 * locks. So another connection ends it (P5).
 *
 * @internal
 */
final class MySqlConnection implements OpenConnection
{
    private const string MACHINE = 'SELECT @@server_uuid';

    private readonly string $id;

    private readonly string $machine;

    private bool $isWaiting = false;

    /**
     * @param int $seconds how long PHP waits for an answer
     * @param Closure(): OpenConnection $another opens a connection of the same account
     */
    public function __construct(
        private readonly OpenConnection $server,
        private readonly int $seconds,
        private readonly Closure $another,
    ) {
        $this->id = ScalarQuery::value($server, 'SELECT CONNECTION_ID()');
        $this->machine = ScalarQuery::value($server, self::MACHINE);
    }

    #[Override]
    public function run(string $sql): void
    {
        $this->wait(fn() => $this->server->run($sql));
    }

    #[Override]
    public function query(Statement $statement): Result
    {
        return $this->wait(fn(): Result => $this->server->query($statement));
    }

    #[Override]
    public function stopWaiting(): void
    {
        if ($this->isWaiting) {
            $this->endStatement();
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function wait(Closure $work): mixed
    {
        $end = hrtime(true) + $this->seconds * 1_000_000_000;
        $this->isWaiting = true;

        try {
            return $work();
        } catch (Throwable $error) {
            if (hrtime(true) >= $end) {
                $this->endStatement();
            }

            throw $error;
        } finally {
            $this->isWaiting = false;
        }
    }

    private function endStatement(): void
    {
        try {
            $another = ($this->another)();

            // Behind the same address, another machine gives the same number to a connection that works.
            if (ScalarQuery::value($another, self::MACHINE) === $this->machine) {
                $another->run("KILL {$this->id}");
            }
        } catch (SqlError $error) {
            Log::write(LogRecord::failure(ExceptionFields::of($error)));
        }
    }
}
