<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use RuntimeException;

/**
 * The file `bootstrap/routes.php` of a project, where each version lists its domains:
 * `->version(1, UserRoutes::all())`. The commands add to these calls, and leave the rest of the file as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiRoutes
{
    /** The file, from the project. */
    public const string FILE = 'bootstrap/routes.php';

    /** What a call holds, down to the calls inside it. */
    private const string INSIDE = '((?:[^()]|\([^()]*\))*)';

    private const int WIDTH = 120;

    public function __construct(private string $basePath) {}

    /**
     * The last version that the file serves, 0 when it has none.
     */
    public function lastVersion(): int
    {
        preg_match_all('/->version\(\s*(\d+)/', $this->contents(), $matches);

        return max([0, ...array_map(intval(...), $matches[1])]);
    }

    /**
     * The contents of the file once a version, added when it is missing, lists the domain of a resource.
     *
     * @throws RuntimeException when the file does not declare its versions as Orbel writes them
     */
    public function with(ResourceNames $names, int $version): string
    {
        $domain = $names->model . 'Routes::all()';
        $contents = $this->contents();
        $listed = $this->domains($version) === null
            ? $this->started($version, $domain)
            : $this->replaced($version, static fn(string $code): string => self::listing($code, $domain));

        return $contents === $listed ? $contents : self::import($listed, sprintf(
            'App\%s\%sRoutes',
            $names->plural,
            $names->model,
        ));
    }

    /**
     * The contents of the file with a version after the last one, which serves the same domains.
     *
     * @throws RuntimeException when the file has no version to start from
     */
    public function withNext(): string
    {
        $last = $this->lastVersion();
        $domains = $this->domains($last) ?? throw self::unknown($last);

        return $this->started($last + 1, trim($domains, ", \n"));
    }

    /**
     * The contents of the file that deprecates a version, since today unless it was before.
     *
     * @throws RuntimeException when the file does not declare the version
     */
    public function deprecating(int $version, ?string $sunset): string
    {
        $deprecate = static function (string $code, string $earlier) use ($version, $sunset): string {
            preg_match("/'(\d{4}-\d\d-\d\d)'/", $earlier, $since);
            $dates = ($since[1] ?? gmdate('Y-m-d')) . ($sunset === null ? '' : "', '" . $sunset);

            return sprintf("%s\n    ->deprecate(%d, '%s')", $code, $version, $dates);
        };

        return $this->replaced($version, $deprecate);
    }

    /**
     * @return string the file, from the project
     */
    public function write(string $contents): string
    {
        Files::write($this->basePath . '/' . self::FILE, $contents);

        return self::FILE;
    }

    /**
     * @throws RuntimeException out of a project
     */
    private function contents(): string
    {
        return Files::read($this->basePath . '/' . self::FILE) ?? throw new RuntimeException(sprintf(
            'There is no %s here: run the command at the root of the project.',
            self::FILE,
        ));
    }

    /**
     * The domains that a version lists, as they are written; null without the version.
     */
    private function domains(int $version): ?string
    {
        $isListed = preg_match(self::call('version', $version), $this->contents(), $match) === 1;

        return $isListed ? $match[1] : null;
    }

    /**
     * The file with one more version after the last one.
     *
     * @throws RuntimeException when the file has no version yet
     */
    private function started(int $version, string $domains): string
    {
        $call = self::fitted($version, $domains);

        return $this->replaced(
            $this->lastVersion(),
            static fn(string $code, string $deprecation): string => $code . $deprecation . "\n    " . $call,
        );
    }

    /**
     * The file with the call of a version replaced, and the call that deprecates it, if any.
     *
     * @param callable(string, string): string $replace receives both calls
     *
     * @throws RuntimeException when the file does not declare the version
     */
    private function replaced(int $version, callable $replace): string
    {
        $contents = $this->contents();
        $pattern = sprintf('/(%s)(\s*%s)?/', trim(self::call('version', $version), '/'), trim(
            self::call('deprecate', $version),
            '/',
        ));

        return preg_match($pattern, $contents, $match, PREG_UNMATCHED_AS_NULL) === 1
            ? str_replace((string) $match[0], $replace((string) $match[1], (string) $match[3]), $contents)
            : throw self::unknown($version);
    }

    private static function call(string $method, int $version): string
    {
        return sprintf('/->%s\(\s*%d\b%s\)/', $method, $version, self::INSIDE);
    }

    /**
     * The call of a version with one more domain at its end.
     */
    private static function listing(string $call, string $domain): string
    {
        preg_match('/^->version\(\s*(\d+)(.*)\)$/s', $call, $match);
        [, $version, $domains] = $match + ['', '0', ''];

        return str_contains($domains, "\n")
            ? sprintf('%s,%s%s)', rtrim(substr($call, 0, -1), ", \n"), "\n        {$domain},", "\n    ")
            : self::fitted((int) $version, trim($domains . ', ' . $domain, ', '));
    }

    /**
     * The call of a version, on a line when it fits, otherwise with a domain per line.
     */
    private static function fitted(int $version, string $domains): string
    {
        $line = sprintf('->version(%s)', $version . ($domains === '' ? '' : ', ' . $domains));
        $fits = !str_contains($line, "\n") && strlen($line) + strlen("    \n") <= self::WIDTH;
        $list = (string) preg_replace('/,\s*/', ",\n        ", $domains);

        return $fits ? $line : sprintf("->version(\n        %d,\n        %s,\n    )", $version, $list);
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

    private static function unknown(int $version): RuntimeException
    {
        return new RuntimeException(sprintf(
            '%s has no version %d, written as ->version(1, UserRoutes::all()): nothing was written.',
            self::FILE,
            max(1, $version),
        ));
    }
}
