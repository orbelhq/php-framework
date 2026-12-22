<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\ApiRoutes;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Routing\RoutesFiles;
use Override;
use RuntimeException;

/**
 * `orbel version:new`: the next version of the API serves the domains of the last one, listed in `routes/api.php`. The
 * routes files of a project that has a file per version, such as `routes/v1.php`, are copied to `routes/v2.php`.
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
        return 'Start the next API version: it serves the domains of the last version';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $last = new ApiRoutes($this->basePath)->lastVersion()
            ?? throw new RuntimeException('No version in routes/api.php: there is no version to start from.');
        $next = sprintf('Change in v%d only what breaks clients; v%d keeps working.', $last + 1, $last);
        $output->files($arguments, 'Written', [...$this->copyFiles($last), ...$this->copyList($last)], $next);

        return 0;
    }

    /**
     * @return list<string> the copies of the `routes/v{n}` files of the version
     */
    private function copyFiles(int $version): array
    {
        $files = RoutesFiles::in($this->basePath . '/routes')[$version] ?? [];

        return array_map(fn(string $file): string => $this->copy($file, $version), $files);
    }

    /**
     * Lists the domains of the version in the next one.
     *
     * @return list<string> `routes/api.php`, when it lists the version
     */
    private function copyList(int $version): array
    {
        $routes = new ApiRoutes($this->basePath);

        if (!in_array($version, $routes->versions(), true)) {
            return [];
        }

        $routes->copy($version, $version + 1);

        return [ApiRoutes::FILE];
    }

    /**
     * Copies a routes file of the version to the next one, such as `routes/v1/users.php` to `routes/v2/users.php`.
     *
     * @return string the copy, from the project folder
     */
    private function copy(string $file, int $version): string
    {
        $from = substr($file, strlen($this->basePath) + 1);
        $to = sprintf('routes/v%d%s', $version + 1, substr($from, strlen('routes/v' . $version)));
        Files::copy($file, $this->basePath . '/' . $to);

        return $to;
    }
}
