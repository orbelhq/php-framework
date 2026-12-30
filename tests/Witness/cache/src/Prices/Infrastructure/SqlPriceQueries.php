<?php

declare(strict_types=1);

namespace Pricing\Prices\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Cache\Cache;
use Override;
use Pricing\Prices\Application\DescribedPriceView;
use Pricing\Prices\Application\PriceQueries;
use Pricing\Prices\Application\PriceView;
use Pricing\Prices\Domain\PriceId;

final readonly class SqlPriceQueries implements PriceQueries
{
    private const int HOUR = 3_600;

    private const int YEAR = 365 * 86_400;

    public function __construct(private PriceReader $prices, private Cache $cache) {}

    #[Override]
    public function getPrice(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("price:{$priceId->value}", self::HOUR, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getBriefReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("brief-reading:{$priceId->value}", 1, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getLongReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("long-reading:{$priceId->value}", self::YEAR, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getSlowReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("slow-reading:{$priceId->value}", self::HOUR, fn() => $this->readSlowly($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getLargeReading(Caller $caller, PriceId $priceId): DescribedPriceView
    {
        return $this->cache
            ->remember("large-reading:{$priceId->value}", self::HOUR, fn() => $this->readLarge($priceId))
            ->get(DescribedPriceView::class);
    }

    #[Override]
    public function getOversizedReading(Caller $caller, PriceId $priceId): DescribedPriceView
    {
        return $this->cache
            ->remember("oversized-reading:{$priceId->value}", self::HOUR, fn() => $this->readOversized($priceId))
            ->get(DescribedPriceView::class);
    }

    private function readSlowly(PriceId $priceId): PriceView
    {
        sleep(1);

        return $this->prices->read($priceId);
    }

    private function readLarge(PriceId $priceId): DescribedPriceView
    {
        return $this->prices->describe($priceId, str_repeat('é', 100_000));
    }

    private function readOversized(PriceId $priceId): DescribedPriceView
    {
        return $this->prices->describe($priceId, bin2hex(random_bytes(1_500_000)));
    }
}
