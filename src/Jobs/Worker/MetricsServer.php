<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use RuntimeException;

/**
 * Shows the health and the numbers of the worker, on an internal port (F22). A process of its own gives each answer, so
 * a silent database or a slow reader keeps nobody waiting.
 *
 * @internal
 */
final class MetricsServer
{
    private const int MOST_READERS_AT_ONCE = 8;

    /** @var list<ChildProcess> */
    private array $answering = [];

    /** @param resource $socket */
    private function __construct(private readonly mixed $socket) {}

    /** @param string $address such as `127.0.0.1:9465` */
    public static function listen(string $address): self
    {
        $reason = '';
        $socket = self::quietly(static function () use ($address, &$reason): mixed {
            return stream_socket_server("tcp://{$address}", $code, $reason);
        });

        return is_resource($socket) ? new self($socket) : throw new RuntimeException(
            "The worker cannot show its health at {$address}: {$reason}. "
            . 'Change METRICS_HOST, or METRICS_WORKER_PORT when another program has this port (O17).',
        );
    }

    /**
     * Waits for a reader during this time.
     *
     * @param Closure(string): OutgoingResponse $answer receives the path
     */
    public function serve(float $seconds, Closure $answer): void
    {
        $reader = self::quietly(fn(): mixed => stream_socket_accept($this->socket, $seconds));
        array_map(static fn(ChildProcess $process) => $process->look(), $this->answering);
        $this->answering = array_values(
            array_filter($this->answering, static fn(ChildProcess $process): bool => !$process->hasEnded),
        );

        if (is_resource($reader) && count($this->answering) < self::MOST_READERS_AT_ONCE) {
            $this->answering[] = ChildProcess::start(
                fn() => $this->closeThen(static fn() => HttpExchange::on($reader)->run($answer)),
            );
        }
    }

    /**
     * For the other processes: otherwise they would keep the port after the main one.
     *
     * @param Closure(): void $work
     */
    public function closeThen(Closure $work): void
    {
        fclose($this->socket);
        $work();
    }

    /**
     * PHP warns when nobody came, and when a signal ends the wait.
     *
     * @param Closure(): mixed $work
     */
    private static function quietly(Closure $work): mixed
    {
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            return $work();
        } finally {
            restore_error_handler();
        }
    }
}
