<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;
use RuntimeException;

/**
 * `orbel version:new`: the next version of the API, `routes/v2.php`, starts as a copy of the last one.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class VersionNewCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'version:new';
    }

    #[Override]
    public function description(): string
    {
        return 'Start the next API version: copy the last routes/vN.php to routes/vN+1.php';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $last = self::lastVersion($this->basePath . '/routes');

        if ($last === null) {
            throw new RuntimeException('No routes/v1.php: there is no version to start from.');
        }

        $file = sprintf('routes/v%d.php', $last + 1);
        copy(sprintf('%s/routes/v%d.php', $this->basePath, $last), $this->basePath . '/' . $file);
        $next = sprintf('Change in %s only what breaks clients; v%d keeps working.', $file, $last);
        $output->result($arguments, ['files' => [$file], 'next' => $next], 'Created: ' . $file . PHP_EOL . $next);

        return 0;
    }

    public static function lastVersion(string $routes): ?int
    {
        $files = glob($routes . '/v*.php');
        $versions = [];

        foreach ($files === false ? [] : $files as $file) {
            if (preg_match('/^v([0-9]+)\.php$/', basename($file), $match) === 1) {
                $versions[] = (int) $match[1];
            }
        }

        return $versions === [] ? null : max($versions);
    }
}
