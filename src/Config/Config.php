<?php

declare(strict_types=1);

namespace Orbel\Config;

/**
 * Read-only configuration, read with dot notation: `app.debug`.
 */
final readonly class Config
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values) {}

    /**
     * Loads every `config/*.php` file. Each file returns an array and receives `$env`.
     */
    public static function load(string $directory, Env $env): self
    {
        $values = [];
        $files = glob(rtrim($directory, '/') . '/*.php');

        foreach ($files === false ? [] : $files as $file) {
            $values[basename($file, '.php')] = (static fn(Env $env): mixed => require $file)($env);
        }

        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->values;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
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
