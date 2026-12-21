<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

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
        $version = $arguments->first() ?? '';
        $sunset = $arguments->options['sunset'] ?? null;
        $sunset = is_string($sunset) ? $sunset : null;

        if (!ctype_digit($version) || !is_file(sprintf('%s/routes/v%s.php', $this->basePath, $version))) {
            $message = sprintf('No routes/v%s.php: give an existing version, such as 1.', $version);

            throw new InvalidArgumentException($message);
        }

        $today = gmdate('Y-m-d');

        if ($sunset !== null && self::dates(['deprecation' => $today, 'sunset' => $sunset]) === null) {
            throw new InvalidArgumentException('Give the sunset date as YYYY-MM-DD, from today: --sunset=2027-07-01.');
        }

        $deprecated = $this->deprecated();
        $deprecated[(int) $version] = ['deprecation' => $today, 'sunset' => $sunset];
        ksort($deprecated);
        $this->write($deprecated);
        $headers = $sunset === null ? '' : ' and Sunset ' . $sunset;
        $next = sprintf('Every v%s response now carries the Deprecation header%s.', $version, $headers);
        $output->files($arguments, 'Updated', ['config/versions.php'], $next);

        return 0;
    }

    /**
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private function deprecated(): array
    {
        $env = Env::load($this->basePath . '/.env');
        $list = Config::load($this->basePath . '/config', $env)->get('versions.deprecated');
        $list = is_array($list) ? $list : [];
        $deprecated = [];

        foreach ($list as $version => $dates) {
            $dates = self::dates($dates);

            if (is_int($version) && $dates !== null) {
                $deprecated[$version] = $dates;
            }
        }

        return $deprecated;
    }

    /**
     * The dates of an entry, or null when the entry is not a deprecation date with no sunset or a later one, as
     * the application reads them.
     *
     * @return ?array{deprecation: string, sunset: ?string}
     */
    private static function dates(mixed $dates): ?array
    {
        $dates = is_array($dates) ? $dates : [];
        $deprecation = Date::parse($dates['deprecation'] ?? null);
        $sunset = Date::parse($dates['sunset'] ?? null);
        $unreadSunset = isset($dates['sunset']) && ($sunset === null || $sunset < $deprecation);

        if ($deprecation === null || $unreadSunset) {
            return null;
        }

        return ['deprecation' => $deprecation->format('Y-m-d'), 'sunset' => $sunset?->format('Y-m-d')];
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
