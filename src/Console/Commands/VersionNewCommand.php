<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Filesystem\Files;
use Orbel\Routing\RoutesFiles;
use Override;
use RuntimeException;

/**
 * `orbel version:new`: the next version of the API starts as a copy of the routes files of the last one, such as
 * `routes/v1.php` and `routes/v1/users.php` copied to `routes/v2.php` and `routes/v2/users.php`.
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
        return 'Start the next API version: copy the routes files of the last version to the next one';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $versions = RoutesFiles::in($this->basePath . '/routes');
        $last = array_key_last($versions)
            ?? throw new RuntimeException('No routes/v1.php nor routes/v1/: there is no version to start from.');
        $copy = fn(string $file): string => $this->copy($file, $last);
        $next = sprintf('Change in v%d only what breaks clients; v%d keeps working.', $last + 1, $last);
        $output->files($arguments, 'Created', array_map($copy, $versions[$last]), $next);

        return 0;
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
