<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Cache\CacheStore;
use Orbel\Tests\Cache\ProjectCache;
use Override;
use Psr\SimpleCache\CacheInterface;

final readonly class CallingShelf implements CacheStore
{
    #[Override]
    public static function name(): string
    {
        return 'calling-shelf';
    }

    #[Override]
    public function open(): CacheInterface
    {
        new ForgivingPaymentGateway()->pay('Emma');

        return new ProjectCache();
    }
}
