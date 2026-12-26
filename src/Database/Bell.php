<?php

declare(strict_types=1);

namespace Orbel\Database;

use Orbel\Filesystem\Files;

/**
 * Wakes the write that waits for the one of another process: `<database>-bell`, a named pipe that each transaction
 * writes a byte in when it ends. It gives no right, and only makes a wait shorter: the one that waits asks SQLite again
 * after 10 ms without a ring, such as after a crash. Without the extension `posix`, or on a disk that has no pipe, it
 * asks four times in a millisecond.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Bell
{
    /** The longest wait for a ring, in microseconds. */
    private const int PAUSE = 10_000;

    /** The wait without a pipe, in microseconds. */
    private const int PAUSE_WITHOUT_PIPE = 250;

    /** The bytes that a pipe holds on Linux: the rings that nobody waited for go at once. */
    private const int CAPACITY = 65_536;

    /**
     * @param resource|null $pipe
     */
    private function __construct(private mixed $pipe) {}

    /**
     * The bell of a file of SQLite.
     */
    public static function of(string $database): self
    {
        $create = static fn(string $path): bool => function_exists('posix_mkfifo') && posix_mkfifo($path, 0o600);
        $path = Companion::path($database, '-bell', $create);

        return new self(file_exists($path) && filetype($path) === 'fifo' ? self::open($path) : null);
    }

    /**
     * A pipe that is full stays so: it already wakes the one that waits.
     */
    public function ring(): void
    {
        $pipe = $this->pipe;

        if ($pipe !== null) {
            Files::attempt(static fn(): int|false => fwrite($pipe, '.'), 'write in the bell of the database');
        }
    }

    public function wait(): void
    {
        if ($this->pipe === null) {
            usleep(self::PAUSE_WITHOUT_PIPE);

            return;
        }

        $ready = [$this->pipe];
        $none = null;
        // A signal ends the wait with `false`: like a ring, it only makes the next question come sooner.
        Files::attempt(
            static fn(): array => [stream_select($ready, $none, $none, 0, self::PAUSE)],
            'wait for the bell of the database',
        );
        fread($this->pipe, self::CAPACITY);
    }

    /**
     * Opens the pipe to read and to write, so that opening it waits for no other process.
     *
     * @return resource
     */
    private static function open(string $path): mixed
    {
        return Files::attempt(static fn() => fopen($path, 'r+n'), sprintf('open "%s"', $path));
    }
}
