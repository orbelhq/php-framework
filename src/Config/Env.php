<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\LocalPath;

/**
 * Read-only environment: values from `.env`, overridden by the real process environment. Once loaded, a relative path,
 * of the file or of the process environment, is read from the folder of the `.env`, the project, made absolute: it
 * does not depend on the working folder of the server. A path that starts with a drive, such as `C:data`, is kept as
 * written.
 */
final readonly class Env
{
    private const string QUOTED = '/^\s*(?:"([^"]*)"|\'([^\']*)\')\s*(?:\s#.*)?\z/s';

    /** The values of `APP_ENV` of a developer: any other one, even misspelled, is a server. */
    private const array DEVELOPMENTS = ['local', 'development', 'testing'];

    private const array BOOLEANS = [
        '1' => true, 'true' => true, 'yes' => true, 'on' => true,
        '0' => false, 'false' => false, 'no' => false, 'off' => false,
    ];

    /**
     * @param array<string, string> $values
     * @param string $folder the folder that a relative path starts from; none keeps it as it is
     */
    public function __construct(private array $values, private string $folder = '') {}

    /**
     * @param array<string, string> $settings those that replace the ones of the file and of the process, for a test
     */
    public static function load(string $file, array $settings = []): self
    {
        $values = self::parse(Files::read($file) ?? '');
        $folder = dirname($file);
        $absolute = realpath($folder);

        return new self(array_replace($values, getenv(), $settings), $absolute === false ? $folder : $absolute);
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
     * A value of the environment, as text. Read a path with {@see path()}.
     */
    public function get(string $name, string $default = ''): string
    {
        return $this->values[$name] ?? $default;
    }

    /**
     * Whether `APP_ENV` is `local`, `development` or `testing`: there alone `APP_DEBUG` counts, and `orbel db reset`
     * may erase the database.
     */
    public function isDevelopment(): bool
    {
        return in_array($this->get('APP_ENV'), self::DEVELOPMENTS, true);
    }

    /**
     * A path of this machine ({@see LocalPath}), such as `CACHE_PATH`, safe for a file function.
     * An empty value takes the default, written in the code. Once the `.env` is loaded, a relative path, the value or
     * the default, starts at its folder: `CACHE_PATH=storage/cache` is a folder of the project.
     *
     * @throws InvalidArgumentException when the value is not such a path
     */
    public function path(string $name, string $default = ''): string
    {
        $value = $this->get($name);
        $path = $value === '' ? $default : $value;

        return LocalPath::of($path, $this->folder) ?? throw new InvalidArgumentException(
            sprintf('%s must be a path of this machine, not "%s".', $name, $path),
        );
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
