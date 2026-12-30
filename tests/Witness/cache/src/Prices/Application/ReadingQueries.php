<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Domain\ListOf;
use Pricing\Prices\Domain\PriceId;

/** What the cache keeps in each of its forms, and what it refuses to keep. */
interface ReadingQueries
{
    /** @return Page<ListedPriceView> */
    #[ListOf(ListedPriceView::class)]
    public function listPrices(Caller $caller, PageRequest $page): Page;

    public function getTwoReadings(Caller $caller, PriceId $priceId): TwoReadingsView;

    public function getPlainReading(Caller $caller, PriceId $priceId): PriceView;

    public function getDescribedReading(Caller $caller, PriceId $priceId): DescribedPriceView;

    public function getInstantReading(Caller $caller, PriceId $priceId): PriceView;

    public function getTooLongReading(Caller $caller, PriceId $priceId): PriceView;
}
