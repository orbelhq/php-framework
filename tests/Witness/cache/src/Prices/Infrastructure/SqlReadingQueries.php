<?php

declare(strict_types=1);

namespace Pricing\Prices\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Cache\Cache;
use Orbel\Persistence\Reads;
use Override;
use Pricing\Prices\Application\DescribedPriceView;
use Pricing\Prices\Application\ListedPriceView;
use Pricing\Prices\Application\PriceView;
use Pricing\Prices\Application\ReadingQueries;
use Pricing\Prices\Application\TwoReadingsView;
use Pricing\Prices\Domain\PriceId;

final readonly class SqlReadingQueries implements ReadingQueries
{
    private const int HOUR = 3_600;

    private const int TOO_LONG = 400 * 86_400;

    public function __construct(private Reads $reads, private PriceReader $prices, private Cache $cache) {}

    #[Override]
    public function listPrices(Caller $caller, PageRequest $page): Page
    {
        return $this->cache
            ->remember("prices:{$page->limit}:{$page->cursor}", self::HOUR, fn() => $this->readPage($page))
            ->page(ListedPriceView::class);
    }

    #[Override]
    public function getTwoReadings(Caller $caller, PriceId $priceId): TwoReadingsView
    {
        $prices = $this->cache
            ->remember("two-readings:{$priceId->value}", self::HOUR, fn() => $this->readTwice($priceId))
            ->list(PriceView::class);

        return new TwoReadingsView($prices);
    }

    #[Override]
    public function getPlainReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("plain-reading:{$priceId->value}", self::HOUR, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getDescribedReading(Caller $caller, PriceId $priceId): DescribedPriceView
    {
        $query = fn(): DescribedPriceView => $this->prices->describe($priceId, 'described');

        return $this->cache
            ->remember("plain-reading:{$priceId->value}", self::HOUR, $query)
            ->get(DescribedPriceView::class);
    }

    #[Override]
    public function getInstantReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("instant-reading:{$priceId->value}", 0, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    #[Override]
    public function getTooLongReading(Caller $caller, PriceId $priceId): PriceView
    {
        return $this->cache
            ->remember("too-long-reading:{$priceId->value}", self::TOO_LONG, fn() => $this->prices->read($priceId))
            ->get(PriceView::class);
    }

    /** @return Page<ListedPriceView> */
    private function readPage(PageRequest $page): Page
    {
        return $this->reads->page($page)->of(ListedPriceView::class, 'FROM prices ORDER BY amount');
    }

    /** @return list<PriceView> */
    private function readTwice(PriceId $priceId): array
    {
        return [$this->prices->read($priceId), $this->prices->read($priceId)];
    }
}
