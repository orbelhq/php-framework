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
 * `orbel cache:prune`: deletes the expired entries, which a key never read again leaves on disk. A FrankenPHP worker
 * prunes on its own; under another server, run it from cron (see UPGRADE.md).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CachePruneCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'cache:prune';
    }

    #[Override]
    public function description(): string
    {
        return 'Delete the expired entries of the cache (storage/cache)';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $pruned = new AppLoader($this->basePath)->load()->container->make(Cache::class)->prune();
        $text = $pruned ? 'Expired cache entries deleted.' : 'Some expired cache entries are left for the next run.';
        $output->result($arguments, ['pruned' => $pruned], $text);

        return $pruned ? 0 : 1;
    }
}
