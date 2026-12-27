<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\ApiVersions;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

/**
 * `orbel version new`: opens the next version of the API, which serves the domains as the last one does.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class VersionNewCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'version new';
    }

    #[Override]
    public function description(): string
    {
        return 'Open the next version of the API, which starts as the last one';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $versions = new ApiVersions($this->basePath);
        $last = $versions->last();
        $file = $versions->write($versions->opening($last + 1));
        $next = 'v%1$d answers as v%2$d: write UserV%1$dRoutes for a domain that changes. v%2$d keeps working.';
        $output->files($arguments, [$file], sprintf($next, $last + 1, $last));

        return 0;
    }
}
