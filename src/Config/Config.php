<?php

declare(strict_types=1);

namespace Orbel\Config;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\PhpFile;

/**
 * Read-only configuration, read with dot notation: `app.debug`.
 */
final readonly class Config
{
    private const string EXAMPLE = 'return static fn(Env $env): array => [...];';

    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values) {}

    /**
     * Loads every `config/*.php` file. Each file returns a function that receives the `Env` and returns its values,
     * such as `return static fn(Env $env): array => ['name' => $env->get('APP_NAME', 'Orbel API')];`.
     */
    public static function load(string $directory, Env $env): self
    {
        $values = [];

        foreach (Files::matching(rtrim($directory, '/') . '/*.php') as $file) {
            $values[basename($file, '.php')] = PhpFile::closure($file, self::EXAMPLE)($env);
        }

        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $found = array_reduce(explode('.', $key), self::step(...), [$this->values]);

        return $found === [] ? $default : $found[0];
    }

    /**
     * @param array{0?: mixed} $found the value found so far, wrapped, or nothing once a segment is missing
     *
     * @return array{0?: mixed}
     */
    private static function step(array $found, string $segment): array
    {
        return self::child($found[0] ?? null, $segment);
    }

    /**
     * @return array{0?: mixed} the value under this segment, wrapped, or nothing when there is none
     */
    private static function child(mixed $value, string $segment): array
    {
        return is_array($value) && array_key_exists($segment, $value) ? [$value[$segment]] : [];
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);

        return is_string($value) ? $value : $default;
    }
}
