<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Cache\Cache;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\AppLoader;
use Override;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CacheClearCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'cache:clear';
    }

    #[Override]
    public function description(): string
    {
        return 'Delete every entry of the cache (storage/cache)';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        new AppLoader($this->basePath)->load()->container()->make(Cache::class)->clear();
        $output->result($arguments, ['cleared' => true], 'Cache cleared.');

        return 0;
    }
}
