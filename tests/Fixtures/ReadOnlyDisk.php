<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * A stream wrapper for `readonly-disk://`: files open and lock like on a disk that refuses every write, such as a
 * full or read-only disk. Folders exist; files are empty.
 */
final class ReadOnlyDisk
{
    public const string SCHEME = 'readonly-disk';

    /** @var resource|null */
    public $context;

    /**
     * @return array<string, int>
     */
    public function url_stat(string $path, int $flags): array
    {
        return ['mode' => str_ends_with($path, '.json') ? 0o100644 : 0o040755, 'size' => 0];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return true;
    }

    public function stream_lock(int $operation): bool
    {
        return true;
    }

    public function stream_read(int $count): string
    {
        return '';
    }

    public function stream_eof(): bool
    {
        return true;
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return true;
    }

    public function stream_tell(): int
    {
        return 0;
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100644, 'size' => 0];
    }

    public function stream_truncate(int $size): bool
    {
        return false;
    }

    public function stream_write(string $bytes): int
    {
        return 0;
    }
}
