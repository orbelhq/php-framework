<?php

declare(strict_types=1);

namespace Orbel\Files;

use finfo;
use Generator;
use RuntimeException;

/**
 * PHP erases it as soon as nobody holds it, whatever stops the request.
 *
 * @internal
 */
final readonly class TemporaryFile
{
    /** @param resource $stream */
    private function __construct(public mixed $stream) {}

    public static function open(): self
    {
        $stream = tmpfile();

        return $stream === false
            ? throw new RuntimeException('The temporary folder refuses a file.')
            : new self($stream);
    }

    public function write(string $piece): void
    {
        if (fwrite($this->stream, $piece) !== strlen($piece)) {
            throw new RuntimeException('A temporary file was not written. Is the disk full?');
        }
    }

    /** The bytes are on the disk when this ends, not only in the memory of the system. */
    public function copyTo(string $path): void
    {
        $copy = fopen($path, 'x');

        if ($copy === false) {
            throw new RuntimeException('A file cannot be stored.');
        }

        if (stream_copy_to_stream($this->fromTheStart(), $copy) !== $this->size() || !fsync($copy) || !fclose($copy)) {
            throw new RuntimeException('A file was not stored. Is the disk full?');
        }
    }

    /** @return Generator<string> */
    public function pieces(): Generator
    {
        return FilePieces::of($this->stream);
    }

    /** @return resource */
    public function fromTheStart(): mixed
    {
        rewind($this->stream);

        return $this->stream;
    }

    /** @return string in hexadecimal */
    public function sha256(): string
    {
        $hash = hash_init('sha256');
        hash_update_stream($hash, $this->fromTheStart());

        return hash_final($hash);
    }

    /** @return string what its first bytes say, whatever the caller says */
    public function type(): string
    {
        return (string) new finfo(FILEINFO_MIME_TYPE)->file($this->path());
    }

    /** @return int in bytes */
    public function size(): int
    {
        return fstat($this->stream)['size'] ?? throw new RuntimeException('A temporary file has no size.');
    }

    private function path(): string
    {
        return stream_get_meta_data($this->stream)['uri'] ?? '';
    }
}
