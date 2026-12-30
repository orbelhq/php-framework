<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Cache\CacheStore;
use Orbel\Tests\Cache\ProjectCache;
use Override;
use Psr\SimpleCache\CacheInterface;

final readonly class EmptyShelf implements CacheStore
{
    #[Override]
    public static function name(): string
    {
        return 'empty-shelf';
    }

    #[Override]
    public function open(): CacheInterface
    {
        return new ProjectCache();
    }
}
