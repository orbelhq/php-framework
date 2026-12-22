<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use DateTimeImmutable;
use InvalidArgumentException;
use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Http\Date;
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
     * @throws InvalidArgumentException when the version has no routes file
     */
    private function version(string $version): string
    {
        return ctype_digit($version) && is_file(sprintf('%s/routes/v%s.php', $this->basePath, $version))
            ? $version
            : throw new InvalidArgumentException(
                sprintf('No routes/v%s.php: give an existing version, such as 1.', $version),
            );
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
        return self::dates(['deprecation' => $from, 'sunset' => $sunset]) === null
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
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private static function entry(int|string $version, mixed $dates): array
    {
        $read = self::dates($dates);

        return is_int($version) && $read !== null ? [$version => $read] : [];
    }

    /**
     * The dates of an entry, or null when the entry is not a deprecation date with no sunset or a later one, as
     * the application reads them.
     *
     * @return ?array{deprecation: string, sunset: ?string}
     */
    private static function dates(mixed $dates): ?array
    {
        return is_array($dates) ? self::readDates($dates) : null;
    }

    /**
     * @param array<array-key, mixed> $dates
     *
     * @return ?array{deprecation: string, sunset: ?string}
     */
    private static function readDates(array $dates): ?array
    {
        $deprecation = self::date($dates, 'deprecation');

        return $deprecation === null ? null : self::withSunset($deprecation, $dates);
    }

    /**
     * @param array<array-key, mixed> $dates
     *
     * @return ?array{deprecation: string, sunset: ?string}
     */
    private static function withSunset(DateTimeImmutable $deprecation, array $dates): ?array
    {
        $sunset = self::date($dates, 'sunset');

        return isset($dates['sunset']) && !self::notBefore($sunset, $deprecation)
            ? null
            : ['deprecation' => $deprecation->format('Y-m-d'), 'sunset' => $sunset?->format('Y-m-d')];
    }

    private static function notBefore(?DateTimeImmutable $sunset, DateTimeImmutable $deprecation): bool
    {
        return $sunset !== null && $sunset >= $deprecation;
    }

    /**
     * @param array<array-key, mixed> $dates
     */
    private static function date(array $dates, string $key): ?DateTimeImmutable
    {
        return Date::parse($dates[$key] ?? null);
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
