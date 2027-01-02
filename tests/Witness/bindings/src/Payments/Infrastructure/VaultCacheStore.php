<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\ExchangeRates;
use Orbel\Cache\CacheStore;
use Orbel\Tests\Cache\ProjectCache;
use Override;
use Psr\SimpleCache\CacheInterface;

final readonly class VaultCacheStore implements CacheStore
{
    public function __construct(private ExchangeRates $rates) {}

    #[Override]
    public static function name(): string
    {
        return 'vault';
    }

    #[Override]
    public function open(): CacheInterface
    {
        $cache = new ProjectCache();
        $cache->set('rates', $this->rates->name());

        return $cache;
    }
}
