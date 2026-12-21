<?php

declare(strict_types=1);

namespace Orbel\Config;

/**
 * Read-only environment: values from `.env`, overridden by the real process environment.
 */
final readonly class Env
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(private array $values) {}

    public static function load(string $file): self
    {
        $values = is_file($file) ? self::parse((string) file_get_contents($file)) : [];

        foreach (getenv() as $name => $value) {
            $values[$name] = $value;
        }

        return new self($values);
    }

    /**
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $values = [];
        $lines = preg_split('/\R/', $contents);

        foreach ($lines === false ? [] : $lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);
            $values[trim($name)] = trim(trim($value), '"\'');
        }

        return $values;
    }

    /**
     * A value of the environment. The environment is set by whoever runs the API, not by its clients: its paths and
     * hosts, such as `STORAGE_PATH` or `DB_HOST`, are trusted for files and connections.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_component
     */
    public function get(string $name, string $default = ''): string
    {
        return $this->values[$name] ?? $default;
    }

    public function bool(string $name, bool $default = false): bool
    {
        $value = $this->values[$name] ?? null;

        return $value === null ? $default : in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }

    public function int(string $name, int $default = 0): int
    {
        $value = $this->values[$name] ?? null;

        return $value !== null && is_numeric($value) ? (int) $value : $default;
    }
}
