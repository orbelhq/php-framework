<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Cache\Cache;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\AppLoader;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * `orbel cache:clear`: empties the `CacheInterface` of the container, then the `Cache` of the files, which still
 * holds the counts of `Throttle` when a project registers a cache of its own. They are one cache by default: the
 * second pass then finds nothing.
 *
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
        return 'Delete every entry of the cache';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $container = new AppLoader($this->basePath)->load()->container;
        $caches = [$container->make(CacheInterface::class), $container->make(Cache::class)];
        $results = array_map(static fn(CacheInterface $cache): bool => $cache->clear(), $caches);
        $cleared = !in_array(false, $results, true);
        $text = $cleared ? 'Cache cleared.' : 'Some cache entries could not be deleted.';
        $output->result($arguments, ['cleared' => $cleared], $text);

        return $cleared ? 0 : 1;
    }
}
