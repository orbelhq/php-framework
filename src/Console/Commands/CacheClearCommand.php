<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Cache\Cache;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * `orbel cache clear`: empties the `CacheInterface` of the project, then the files of the cache, which still hold the
 * counts of the throttle when the project has a cache of its own.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CacheClearCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'cache clear';
    }

    #[Override]
    public function description(): string
    {
        return 'Delete every entry of the cache';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $container = Application::open($this->basePath)->container;
        $caches = [$container->make(CacheInterface::class), $container->make(Cache::class)];
        $cleared = array_map(static fn(CacheInterface $cache): bool => $cache->clear(), $caches) === [true, true];
        $text = $cleared ? 'Cache cleared.' : 'Some entries of the cache could not be deleted.';
        $output->result($arguments, ['cleared' => $cleared], $text);

        return $cleared ? 0 : 1;
    }
}
