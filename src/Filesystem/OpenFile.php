<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

/**
 * An open file or stream whose operations fail with an exception naming it, instead of a warning and `false`. Not
 * `readonly`: closing the handle changes it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class OpenFile
{
    /** The path or URI the file was opened at, as error messages name it. */
    public readonly string $path;

    /**
     * @param resource $handle
     */
    public function __construct(private mixed $handle)
    {
        $this->path = stream_get_meta_data($handle)['uri'] ?? 'the stream';
    }

    /**
     * Takes the lock of the file, as `flock()` does, waiting for it.
     *
     * @param LOCK_SH|LOCK_EX $operation
     *
     * @throws FilesystemException when it cannot be taken
     */
    public function lock(int $operation): void
    {
        Files::attempt(fn(): bool => flock($this->handle, $operation), sprintf('lock "%s"', $this->path));
    }

    /**
     * The whole contents of the file, from its start.
     *
     * @throws FilesystemException when it cannot be read
     */
    public function contents(): string
    {
        $read = fn(): string|false => stream_get_contents($this->handle, null, 0);

        return Files::attempt($read, sprintf('read "%s"', $this->path));
    }

    /**
     * Writes all of the contents at the position of the file: a short write, such as on a full disk, is an error.
     *
     * @throws FilesystemException when it cannot be written
     */
    public function write(string $contents): void
    {
        $written = Files::attempt(fn(): int|false => fwrite($this->handle, $contents), $this->writing());

        if ($written !== strlen($contents)) {
            throw new FilesystemException(sprintf(
                'Cannot %s: %d of %d bytes were written',
                $this->writing(),
                $written,
                strlen($contents),
            ));
        }
    }

    /**
     * Replaces the whole contents of the file.
     *
     * @throws FilesystemException when it cannot be written
     */
    public function rewrite(string $contents): void
    {
        Files::attempt(fn(): bool => ftruncate($this->handle, 0), $this->writing());
        Files::attempt(fn(): bool => rewind($this->handle), $this->writing());
        $this->write($contents);
    }

    /**
     * The permissions of the file, such as `0o600`; null when the stream has none.
     */
    public function mode(): ?int
    {
        $status = fstat($this->handle);

        return $status === false ? null : $status['mode'] & 0o777;
    }

    /**
     * Closes the file, which writes what is left in its buffer and releases its lock.
     *
     * @throws FilesystemException when what is left cannot be written
     */
    public function close(): void
    {
        Files::attempt(fn(): bool => fclose($this->handle), sprintf('close "%s"', $this->path));
    }

    private function writing(): string
    {
        return sprintf('write "%s"', $this->path);
    }
}
