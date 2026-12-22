<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Console\ApiRoutes;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Routing\VersionPolicy;
use Override;

/**
 * `orbel version:deprecate 1 --sunset=2027-07-01`: writes the deprecation in `config/versions.php`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class VersionDeprecateCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'version:deprecate';
    }

    #[Override]
    public function description(): string
    {
        return 'Deprecate an API version: orbel version:deprecate 1 --sunset=2027-07-01';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $version = $this->version($arguments->first() ?? '');
        $today = gmdate('Y-m-d');
        $deprecated = $this->deprecated();
        $kept = self::kept($deprecated, $version, $today);
        $dates = self::sunsetOf($kept, $arguments->options['sunset'] ?? null, $today);
        $this->write(self::with($deprecated, $version, $dates));
        $output->files($arguments, 'Updated', ['config/versions.php'], self::next($version, $dates['sunset']));

        return 0;
    }

    /**
     * @throws InvalidArgumentException when no routes file declares the version
     */
    private function version(string $version): string
    {
        return ctype_digit($version) && in_array($version, $this->versions(), true)
            ? $version
            : throw new InvalidArgumentException(
                sprintf('No routes for v%s: give an existing version, such as 1.', $version),
            );
    }

    /**
     * The versions of the project as their numbers are written, such as `['1', '2']`.
     *
     * @return list<string>
     */
    private function versions(): array
    {
        return array_map(strval(...), new ApiRoutes($this->basePath)->allVersions());
    }

    /**
     * The dates of the version with the `--sunset` date, or with the sunset it had without one.
     *
     * @param array{deprecation: string, sunset: ?string} $dates
     *
     * @return array{deprecation: string, sunset: ?string}
     *
     * @throws InvalidArgumentException when it is not a date from today and from the deprecation
     */
    private static function sunsetOf(array $dates, mixed $sunset, string $today): array
    {
        $from = max($today, $dates['deprecation']);

        return [
            'deprecation' => $dates['deprecation'],
            'sunset' => is_string($sunset) ? self::sunsetFrom($sunset, $from) : $dates['sunset'],
        ];
    }

    private static function sunsetFrom(string $sunset, string $from): string
    {
        return VersionPolicy::datesOf(['deprecation' => $from, 'sunset' => $sunset]) === null
            ? throw new InvalidArgumentException(
                'Give the sunset date as YYYY-MM-DD, from today and from the deprecation: --sunset=2027-07-01.',
            )
            : $sunset;
    }

    /**
     * The dates of the version: a version deprecated before keeps them, its deprecation date being the day it was
     * announced (RFC 9745); a new one is deprecated today, with no sunset.
     *
     * @param array<int, array{deprecation: string, sunset: ?string}> $deprecated
     *
     * @return array{deprecation: string, sunset: ?string}
     */
    private static function kept(array $deprecated, string $version, string $today): array
    {
        return $deprecated[(int) $version] ?? ['deprecation' => $today, 'sunset' => null];
    }

    /**
     * @param array<int, array{deprecation: string, sunset: ?string}> $deprecated
     * @param array{deprecation: string, sunset: ?string} $dates
     *
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private static function with(array $deprecated, string $version, array $dates): array
    {
        $deprecated[(int) $version] = $dates;
        ksort($deprecated);

        return $deprecated;
    }

    private static function next(string $version, ?string $sunset): string
    {
        $headers = $sunset === null ? '' : ' and Sunset ' . $sunset;

        return sprintf('Every v%s response now carries the Deprecation header%s.', $version, $headers);
    }

    /**
     * The versions that config/versions.php deprecates, as the application reads them.
     *
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private function deprecated(): array
    {
        $env = Env::load($this->basePath . '/.env');
        $list = Config::load($this->basePath . '/config', $env)->get('versions.deprecated');
        $deprecated = [];

        foreach (is_array($list) ? $list : [] as $version => $dates) {
            $deprecated += self::entry($version, $dates);
        }

        return $deprecated;
    }

    /**
     * The entry as the application reads it with VersionPolicy::datesOf(), or nothing when it reads none.
     *
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private static function entry(int|string $version, mixed $entry): array
    {
        $dates = VersionPolicy::datesOf($entry);

        return is_int($version) && $dates !== null ? [$version => self::written($dates)] : [];
    }

    /**
     * @param array{deprecation: DateTimeImmutable, sunset: ?DateTimeImmutable} $dates
     *
     * @return array{deprecation: string, sunset: ?string}
     */
    private static function written(array $dates): array
    {
        return [
            'deprecation' => $dates['deprecation']->format('Y-m-d'),
            'sunset' => $dates['sunset']?->format('Y-m-d'),
        ];
    }

    /**
     * @param array<int, array{deprecation: string, sunset: ?string}> $deprecated
     */
    private function write(array $deprecated): void
    {
        $lines = array_map(
            static fn(int $version, array $dates): string => sprintf(
                "        %d => ['deprecation' => '%s', 'sunset' => %s],\n",
                $version,
                $dates['deprecation'],
                $dates['sunset'] === null ? 'null' : "'" . $dates['sunset'] . "'",
            ),
            array_keys($deprecated),
            $deprecated,
        );
        $php = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Config\\Env;\n\n"
            . "// Written by orbel version:deprecate. Each response of a deprecated version carries the Deprecation\n"
            . "// header (RFC 9745) and, with a sunset date, the Sunset header (RFC 8594).\n"
            . "return static fn(Env \$env): array => [\n    'deprecated' => [\n"
            . implode('', $lines) . "    ],\n];\n";

        Folders::create($this->basePath . '/config', Folders::PROJECT_FOLDER);
        Files::write($this->basePath . '/config/versions.php', $php);
    }
}
