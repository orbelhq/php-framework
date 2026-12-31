<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Generator;
use RuntimeException;

/**
 * A file, or one part of it, that a call sends to S3.
 *
 * @internal
 */
final readonly class S3Content
{
    /** @param resource $stream */
    private function __construct(private mixed $stream, private int $start, public int $size) {}

    /** @param resource $stream */
    public static function of(mixed $stream): self
    {
        return new self($stream, 0, fstat($stream)['size'] ?? throw new RuntimeException('A file has no size.'));
    }

    /** @return Generator<int, self> by number, from 1 */
    public function parts(int $bytes): Generator
    {
        for ($number = 1, $start = 0; $start < $this->size; $number++, $start += $bytes) {
            yield $number => new self($this->stream, $start, min($bytes, $this->size - $start));
        }
    }

    /** @return array<int, mixed> what curl needs to send it now */
    public function options(): array
    {
        $sha256 = $this->sha256();
        fseek($this->stream, $this->start);

        return [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $this->stream,
            CURLOPT_INFILESIZE => $this->size,
            // S3 compares it with what it receives. "Expect" would make a small file wait.
            CURLOPT_HTTPHEADER => ["x-amz-content-sha256: {$sha256}", 'Expect:'],
        ];
    }

    /** @return string in hexadecimal */
    private function sha256(): string
    {
        fseek($this->stream, $this->start);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $this->stream, $this->size);

        return hash_final($hash);
    }
}
