<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Filesystem\Files;

/**
 * Read-only environment: values from `.env`, overridden by the real process environment. Once loaded, a relative path,
 * of the file or of the process environment, is read from the folder of the `.env`, the project, made absolute: it
 * does not depend on the working folder of the server. A path that starts with a drive, such as `C:data`, is kept as
 * written.
 */
final readonly class Env
{
    private const string QUOTED = '/^\s*(?:"([^"]*)"|\'([^\']*)\')\s*(?:\s#.*)?\z/s';

    /** A path that does not start at a root, `/` or `\\`, nor at a drive such as `C:`. */
    private const string RELATIVE = '#^(?![a-z]:)[^/\\\\]#i';

    /** The storage folder of a project that names none in `STORAGE_PATH`. */
    private const string STORAGE = 'storage';

    private const array BOOLEANS = [
        '1' => true, 'true' => true, 'yes' => true, 'on' => true,
        '0' => false, 'false' => false, 'no' => false, 'off' => false,
    ];

    /**
     * @param array<string, string> $values
     * @param string $folder the folder that a relative path starts from; none keeps it as it is
     */
    public function __construct(private array $values, private string $folder = '') {}

    public static function load(string $file): self
    {
        $values = self::parse(Files::read($file) ?? '');
        $folder = dirname($file);
        $absolute = realpath($folder);

        return new self(array_replace($values, getenv()), $absolute === false ? $folder : $absolute);
    }

    /**
     * @return array<string, string>
     */
    public static function parse(string $contents): array
    {
        $lines = array_filter(array_map(trim(...), self::lines($contents)), self::isEntry(...));

        return array_column(array_map(self::entry(...), $lines), 1, 0);
    }

    /**
     * @return list<string>
     */
    private static function lines(string $contents): array
    {
        $lines = preg_split('/\R/', $contents);

        return $lines === false ? [] : $lines;
    }

    private static function isEntry(string $line): bool
    {
        return $line !== '' && !str_starts_with($line, '#') && str_contains($line, '=');
    }

    /**
     * @return array{string, string} the name and the value, without the quotes around it
     */
    private static function entry(string $line): array
    {
        $parts = explode('=', $line, 2);

        return [trim($parts[0]), self::value($parts[1] ?? '')];
    }

    /**
     * What follows the `=` of a line: a text between quotes as it is, any other one up to its comment, which starts
     * with a space then `#`. `API_KEY=a#b` has no comment.
     */
    private static function value(string $text): string
    {
        return preg_match(self::QUOTED, $text, $quoted) === 1
            ? $quoted[1] . ($quoted[2] ?? '')
            : trim((string) preg_replace('/\s#.*\z/s', '', $text));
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
     * An empty value takes the default, written in the code. Once the `.env` is loaded, a relative path, the value or
     * the default, starts at its folder: `STORAGE_PATH=storage` is the `storage` folder of the project.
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
        $path = $this->get($name);

        return $this->fromFolder($path === '' ? $default : self::localPath($name, $path));
    }

    /**
     * The folder of `STORAGE_PATH`, `storage` of the project without one, that holds the files the API writes.
     *
     * @throws InvalidArgumentException when it is not a path of this machine
     */
    public function storage(): string
    {
        return $this->path('STORAGE_PATH', self::STORAGE);
    }

    /**
     * The path from the folder of the `.env` when it is relative, such as `storage/database.sqlite`.
     */
    private function fromFolder(string $path): string
    {
        $relative = $this->folder !== '' && preg_match(self::RELATIVE, $path) === 1;

        return $relative ? rtrim($this->folder, '/\\') . '/' . $path : $path;
    }

    private static function localPath(string $name, string $path): string
    {
        if (!self::isLocal($path)) {
            throw new InvalidArgumentException(sprintf('%s must be a path of this machine, not "%s".', $name, $path));
        }

        return $path;
    }

    private static function isLocal(string $path): bool
    {
        $segments = explode('/', str_replace('\\', '/', $path));
        $elsewhere = preg_match('#^([a-z][a-z0-9+.-]+:|[/\\\\]{2})#i', $path) === 1;

        return !$elsewhere && !str_contains($path, "\0") && !in_array('..', $segments, true);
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

        return $host === null ? $default : self::validHost($name, $host);
    }

    /**
     * The host names and IP addresses of a list separated by commas, such as `APP_HOSTS`.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException when an entry is neither
     */
    public function hosts(string $name): array
    {
        $entries = array_map(trim(...), explode(',', $this->values[$name] ?? ''));
        $named = array_filter($entries, static fn(string $entry): bool => $entry !== '');

        return array_values(array_map(static fn(string $host): string => self::validHost($name, $host), $named));
    }

    private static function validHost(string $name, string $host): string
    {
        $named = preg_match('/^[a-z0-9_]([a-z0-9_.-]*[a-z0-9_])?\z/i', $host) === 1;

        if (!$named && filter_var($host, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(
                sprintf('%s must be a host name or an IP address, not "%s".', $name, $host),
            );
        }

        return $host;
    }

    /**
     * True for `true`, `1`, `yes` and `on`, false for `false`, `0`, `no` and `off`, in any case; the default when the
     * variable is missing or empty.
     *
     * @throws InvalidArgumentException when the value is another one
     */
    public function bool(string $name, bool $default = false): bool
    {
        $value = $this->get($name);

        return $value === '' ? $default : self::BOOLEANS[strtolower($value)]
            ?? throw new InvalidArgumentException(sprintf('%s must be true or false, not "%s".', $name, $value));
    }

    /**
     * The default when the variable is missing or empty.
     *
     * @throws InvalidArgumentException when the value is not an integer
     */
    public function int(string $name, int $default = 0): int
    {
        $value = $this->get($name);
        $number = $value === '' ? $default : filter_var($value, FILTER_VALIDATE_INT);

        return $number === false
            ? throw new InvalidArgumentException(sprintf('%s must be an integer, not "%s".', $name, $value))
            : $number;
    }
}
