<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

/**
 * `orbel version:deprecate 1 --sunset=2027-07-01`: writes the deprecation in `config/versions.php`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class VersionDeprecateCommand implements Command
{
    private const string DATE = '/^\d{4}-\d{2}-\d{2}$/';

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

        if ($sunset !== null && preg_match(self::DATE, $sunset) !== 1) {
            throw new InvalidArgumentException('Give the sunset date as YYYY-MM-DD: --sunset=2027-07-01.');
        }

        $deprecated = $this->deprecated();
        $deprecated[(int) $version] = ['deprecation' => gmdate('Y-m-d'), 'sunset' => $sunset];
        ksort($deprecated);
        $this->write($deprecated);
        $headers = $sunset === null ? '' : ' and Sunset ' . $sunset;
        $next = sprintf('Every v%s response now carries the Deprecation header%s.', $version, $headers);
        $file = 'config/versions.php';
        $output->result($arguments, ['files' => [$file], 'next' => $next], 'Updated: ' . $file . PHP_EOL . $next);

        return 0;
    }

    /**
     * @return array<int, array{deprecation: string, sunset: ?string}>
     */
    private function deprecated(): array
    {
        $file = $this->basePath . '/config/versions.php';
        $config = is_file($file) ? require $file : [];
        $list = is_array($config) && is_array($config['deprecated'] ?? null) ? $config['deprecated'] : [];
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
     * @return ?array{deprecation: string, sunset: ?string}
     */
    private static function dates(mixed $dates): ?array
    {
        if (!is_array($dates) || !is_string($dates['deprecation'] ?? null)) {
            return null;
        }

        $sunset = $dates['sunset'] ?? null;

        return ['deprecation' => $dates['deprecation'], 'sunset' => is_string($sunset) ? $sunset : null];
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
        $php = "<?php\n\ndeclare(strict_types=1);\n\n"
            . "// Written by orbel version:deprecate. Each response of a deprecated version carries the Deprecation\n"
            . "// header (RFC 9745) and, with a sunset date, the Sunset header (RFC 8594).\n"
            . "return [\n    'deprecated' => [\n"
            . implode('', $lines) . "    ],\n];\n";

        if (!is_dir($this->basePath . '/config')) {
            mkdir($this->basePath . '/config', 0o777, true);
        }

        file_put_contents($this->basePath . '/config/versions.php', $php);
    }
}
