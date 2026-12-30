<?php

declare(strict_types=1);

namespace KeptText\PriceTexts\Infrastructure;

use KeptText\PriceTexts\Application\PriceText;
use KeptText\PriceTexts\Application\PriceTextQueries;
use KeptText\PriceTexts\Application\PriceTextView;
use Orbel\Application\Caller;
use Orbel\Cache\Cache;
use Override;

final readonly class CachedPriceTextQueries implements PriceTextQueries
{
    public function __construct(private Cache $cache) {}

    #[Override]
    public function getPriceText(Caller $caller): PriceTextView
    {
        return $this->cache
            ->remember('price-text', 60, static fn(): PriceText => new PriceText())
            ->get(PriceTextView::class);
    }
}
