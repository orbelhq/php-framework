<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Filesystem\Files;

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
        $values = self::parse(Files::read($file) ?? '');

        return new self(array_replace($values, getenv()));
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
     * A value of the environment, as text. Read a path with {@see path()} and a host with {@see host()}.
     */
    public function get(string $name, string $default = ''): string
    {
        return $this->values[$name] ?? $default;
    }

    /**
     * A path of this machine, such as `STORAGE_PATH`: never a URL or another stream (`data:`, `php://`...), a path
     * of a network share (`//host/share`), a NUL byte or a `..` that climbs out of a folder. It is safe for a file
     * function, which would otherwise open a URL.
     * The default, written in the code, is taken as it is.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_component
     *
     * @throws InvalidArgumentException when the value is not such a path
     */
    public function path(string $name, string $default = ''): string
    {
        $path = $this->values[$name] ?? null;

        if ($path === null) {
            return $default;
        }

        $segments = explode('/', str_replace('\\', '/', $path));
        $elsewhere = preg_match('#^([a-z][a-z0-9+.-]+:|[/\\\\]{2})#i', $path) === 1;

        if ($elsewhere || str_contains($path, "\0") || in_array('..', $segments, true)) {
            throw new InvalidArgumentException(sprintf('%s must be a path of this machine, not "%s".', $name, $path));
        }

        return $path;
    }

    /**
     * A host name, such as `db` or `db_primary` of a container, or an IP address, such as `DB_HOST`. The default,
     * written in the code, is taken as it is.
     *
     * @psalm-taint-escape ssrf
     *
     * @throws InvalidArgumentException when the value is neither
     */
    public function host(string $name, string $default = ''): string
    {
        $host = $this->values[$name] ?? null;

        if ($host === null) {
            return $default;
        }

        $named = preg_match('/^[a-z0-9_]([a-z0-9_.-]*[a-z0-9_])?\z/i', $host) === 1;

        if (!$named && filter_var($host, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(
                sprintf('%s must be a host name or an IP address, not "%s".', $name, $host),
            );
        }

        return $host;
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
