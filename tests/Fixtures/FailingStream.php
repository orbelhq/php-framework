<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * A stream wrapper (`failing://`) whose files exist, and which fails as a test chooses: it refuses to open them,
 * deletes them while opening, refuses their lock or their mode, or writes one byte less than asked. PHP calls its
 * methods by these names.
 */
final class FailingStream
{
    public const string PROTOCOL = 'failing';

    /** Refuses to open a file. */
    public static bool $refusesToOpen = false;

    /** Deletes the file while refusing to open it, as another worker would. */
    public static bool $deletesOnOpen = false;

    /** Refuses to change the mode of a file, as for a file of another owner. */
    public static bool $refusesMode = false;

    /** The mode of every file. */
    public static int $mode = 0o600;

    /** @var resource|null set by PHP */
    public $context;

    private static bool $deleted = false;

    public static function register(): void
    {
        self::$refusesToOpen = false;
        self::$deletesOnOpen = false;
        self::$refusesMode = false;
        self::$mode = 0o600;
        self::$deleted = false;
        stream_wrapper_register(self::PROTOCOL, self::class);
    }

    public static function unregister(): void
    {
        stream_wrapper_unregister(self::PROTOCOL);
    }

    /**
     * @return array{mode: int, size: int}|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return self::$deleted ? false : $this->stream_stat();
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100000 | self::$mode, 'size' => 0];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$deleted = self::$deletesOnOpen;

        return !self::$refusesToOpen && !self::$deletesOnOpen;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return !self::$refusesMode;
    }

    public function stream_write(string $bytes): int
    {
        return strlen($bytes) - 1;
    }

    public function stream_eof(): bool
    {
        return true;
    }

    public function stream_lock(int $operation): bool
    {
        return false;
    }
}
