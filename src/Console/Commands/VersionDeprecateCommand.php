<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\ApiRoutes;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Http\Date;
use Override;

/**
 * `orbel version deprecate`: announces the end of a version on each of its responses.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class VersionDeprecateCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'version deprecate';
    }

    #[Override]
    public function description(): string
    {
        return 'Announce the end of a version: orbel version deprecate 1 --sunset=2027-07-01';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $version = $arguments->first() ?? '';

        if (preg_match('/^[1-9]\d*\z/', $version) !== 1) {
            throw new InvalidArgumentException('Give the version to deprecate: orbel version deprecate 1');
        }

        $sunset = self::sunset($arguments);
        $routes = new ApiRoutes($this->basePath);
        $file = $routes->write($routes->deprecating((int) $version, $sunset));
        $headers = $sunset === null ? 'the Deprecation header' : "the headers Deprecation and Sunset, {$sunset}";
        $output->files($arguments, [$file], "Each response of v{$version} now carries {$headers}.");

        return 0;
    }

    /**
     * @throws InvalidArgumentException when it is not a day to come
     */
    private static function sunset(Arguments $arguments): ?string
    {
        $day = $arguments->options['sunset'] ?? null;

        if ($day === null) {
            return null;
        }

        return Date::parse($day) !== null && $day >= gmdate('Y-m-d')
            ? (string) $day
            : throw new InvalidArgumentException('Give the day it stops answering, from today: --sunset=2027-07-01');
    }
}
