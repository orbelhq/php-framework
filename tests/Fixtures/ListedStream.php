<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * A stream wrapper (`listed://`) with one folder, `src`, and one empty file in it, whose name a test chooses: Linux
 * stores a name that is not UTF-8, which macOS refuses to create. PHP calls its methods by these names.
 */
final class ListedStream
{
    public const string PROTOCOL = 'listed';

    private const string FOLDER = 'src';

    /** The name of the file. */
    public static string $name = '';

    /** @var resource|null set by PHP */
    public $context;

    /** @var list<string> the names that the open folder has left to give */
    private array $left = [];

    public static function register(string $name): void
    {
        self::$name = $name;
        stream_wrapper_register(self::PROTOCOL, self::class);
    }

    public static function unregister(): void
    {
        stream_wrapper_unregister(self::PROTOCOL);
    }

    public function dir_opendir(string $path, int $options): bool
    {
        $this->left = str_ends_with($path, '/' . self::FOLDER) ? [self::$name] : [self::FOLDER];

        return true;
    }

    public function dir_readdir(): string|false
    {
        return array_shift($this->left) ?? false;
    }

    /**
     * @return array{mode: int, size: int}|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return match (true) {
            str_ends_with($path, '/' . self::FOLDER) => ['mode' => 0o040700, 'size' => 0],
            str_ends_with($path, '/' . self::$name) => $this->stream_stat(),
            default => false,
        };
    }

    public function stream_open(string $path, string $mode): bool
    {
        return str_ends_with($path, '/' . self::$name);
    }

    /**
     * @return array{mode: int, size: int}
     */
    public function stream_stat(): array
    {
        return ['mode' => 0o100600, 'size' => 0];
    }

    public function stream_read(int $length): string
    {
        return '';
    }

    public function stream_eof(): bool
    {
        return true;
    }
}
