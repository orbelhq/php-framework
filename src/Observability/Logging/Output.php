<?php

declare(strict_types=1);

namespace Orbel\Observability\Logging;

use RuntimeException;
use SplQueue;

/** @internal */
final class Output
{
    private const int KEPT_BYTES = 262_144;

    private const int SECONDS_TO_CLOSE = 1;

    public private(set) int $dropped = 0;

    /** @var SplQueue<string> */
    private readonly SplQueue $waiting;

    private int $size = 0;

    /** @param resource $stream */
    public function __construct(private readonly mixed $stream)
    {
        $this->waiting = new SplQueue();

        // A terminal is shared with the shell, which would not understand this mode after the program.
        if (!stream_isatty($stream)) {
            stream_set_blocking($stream, false);
        }
    }

    public static function standard(): self
    {
        $stream = fopen('php://stdout', 'a');

        return new self($stream !== false ? $stream : throw new RuntimeException('The standard output does not open.'));
    }

    /** @return bool false when the line is lost: only this moment knows it */
    public function write(string $line): bool
    {
        $this->flush();

        if ($this->size + strlen($line) > self::KEPT_BYTES) {
            $this->dropped++;

            return false;
        }

        $this->waiting->enqueue($line);
        $this->size += strlen($line);
        $this->flush();

        return true;
    }

    public function close(): void
    {
        $end = microtime(true) + self::SECONDS_TO_CLOSE;
        $this->flush();

        while (!$this->waiting->isEmpty() && microtime(true) < $end) {
            usleep(10_000);
            $this->flush();
        }

        $this->dropped += $this->waiting->count();
        $this->size = 0;

        while (!$this->waiting->isEmpty()) {
            $this->waiting->dequeue();
        }
    }

    private function flush(): void
    {
        while (!$this->waiting->isEmpty()) {
            $line = $this->waiting->dequeue();
            $written = $this->send($line);
            $this->size -= $written;

            if ($written < strlen($line)) {
                $this->waiting->unshift(substr($line, $written));

                return;
            }
        }
    }

    /** PHP warns when the output is full or closed: the line waits, then counts as lost. */
    private function send(string $text): int
    {
        set_error_handler(static fn(): bool => true, E_NOTICE | E_WARNING);

        try {
            return (int) fwrite($this->stream, $text);
        } finally {
            restore_error_handler();
        }
    }
}
