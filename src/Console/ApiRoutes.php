<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Routing\RoutesFiles;
use RuntimeException;

/**
 * The file `routes/api.php` of a project, which lists the domains that each version serves, one line per domain:
 * the generators read its versions and add lines to it, and leave the rest of the file as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiRoutes
{
    /** The file, from the project. */
    public const string FILE = 'routes/' . RoutesFiles::API;

    /** The list of the domains of a version, such as `$v1 = [Users::routes(...)];`, on one line or on many. */
    private const string LIST = '/^\$v%d = \[(?|\n(.*?)^|([^\n]*))\];$/ms';

    /** The function of the file: the lists that it uses, then its calls. */
    private const string FUNCTION = '/^return static function \(Router \$router\)(?: use \(([^)]*)\))?: void \{\n'
        . '(.*?)^\};$/ms';

    private const string COMMENT = '// Version %d of the API, served under /v%d: the routes of each domain, one line '
        . "each.\n";

    private const string EMPTY = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n};\n";

    public function __construct(private string $basePath) {}

    /**
     * The versions of the file: `[1, 2]` when it holds the lists `$v1` and `$v2`.
     *
     * @return list<int>
     */
    public function versions(): array
    {
        preg_match_all('/^\$v(\d+) = \[/m', $this->contents(), $matches);

        return array_map(intval(...), $matches[1]);
    }

    /**
     * The versions of the project, in this file or in the `routes/v{n}` files.
     *
     * @return list<int>
     */
    public function allVersions(): array
    {
        return [...$this->versions(), ...array_keys(RoutesFiles::in($this->basePath . '/routes'))];
    }

    /**
     * The last version of the project; null when it has none.
     */
    public function lastVersion(): ?int
    {
        $versions = $this->allVersions();

        return $versions === [] ? null : max($versions);
    }

    /**
     * The contents of the file once it lists a domain in a version: `Products::routes(...)` for `Products`, imported
     * from `App\Products\Products`. The version is added when it is missing.
     *
     * @throws RuntimeException when the file is not written as Orbel writes it
     */
    public function with(string $domain, int $version): string
    {
        $contents = $this->contents();
        $lines = self::lines($contents, $version);
        $list = self::list($version, sprintf("%s    %s::routes(...),\n", $lines, $domain));
        $listed = $lines === null
            ? self::append($contents, $version, $list)
            : preg_replace_callback(self::pattern($version), static fn(): string => $list, $contents, 1);

        return self::import((string) $listed, sprintf('App\%1$s\%1$s', $domain));
    }

    /**
     * Starts a version with the domains of another one.
     *
     * @throws RuntimeException when the file is not written as Orbel writes it
     */
    public function copy(int $from, int $to): void
    {
        $contents = $this->contents();
        $this->write(self::append($contents, $to, self::list($to, (string) self::lines($contents, $from))));
    }

    /**
     * @return string the file, from the project
     */
    public function write(string $contents): string
    {
        Folders::create($this->basePath . '/routes', Folders::PROJECT_FOLDER);
        Files::write($this->basePath . '/' . self::FILE, $contents);

        return self::FILE;
    }

    private function contents(): string
    {
        return Files::read($this->basePath . '/' . self::FILE) ?? self::EMPTY;
    }

    private static function pattern(int $version): string
    {
        return sprintf(self::LIST, $version);
    }

    /**
     * The lines of the list of a version, each with its comma; null when the file does not have this version.
     */
    private static function lines(string $contents, int $version): ?string
    {
        $isListed = preg_match(self::pattern($version), $contents, $match) === 1;

        return $isListed ? self::complete(rtrim($match[1], ", \n")) : null;
    }

    /**
     * The lines with their indent and their last comma, which a list on one line leaves out.
     */
    private static function complete(string $lines): string
    {
        return $lines === '' ? '' : sprintf("    %s,\n", ltrim($lines));
    }

    private static function list(int $version, string $lines): string
    {
        return sprintf("\$v%d = [\n%s];", $version, $lines);
    }

    /**
     * The file with the list of one more version, which its function serves after the others.
     *
     * @throws RuntimeException when the file does not return the function that Orbel writes
     */
    private static function append(string $contents, int $version, string $list): string
    {
        if (preg_match(self::FUNCTION, $contents, $match) !== 1) {
            self::refuse();
        }

        $function = sprintf(
            "return static function (Router \$router) use (%s): void {\n%s    \$router->version(%d, ...\$v%d);\n};",
            ltrim(sprintf('%s, $v%d', $match[1], $version), ', '),
            $match[2],
            $version,
            $version,
        );

        return str_replace($match[0], sprintf(self::COMMENT, $version, $version) . "{$list}\n\n{$function}", $contents);
    }

    /**
     * The file with the import of the class at its place among the others.
     */
    private static function import(string $contents, string $class): string
    {
        preg_match_all('/^use [^;]+;\n/m', $contents, $matches);
        $before = $matches[0];
        $after = array_unique([...$before, "use {$class};\n"]);
        natcasesort($after);

        return str_replace(implode('', $before), implode('', $after), $contents);
    }

    private static function refuse(): never
    {
        throw new RuntimeException(sprintf(
            '%s must return static function (Router $router) use ($v1): void, which calls $router->version(1, ...$v1).',
            self::FILE,
        ));
    }
}
