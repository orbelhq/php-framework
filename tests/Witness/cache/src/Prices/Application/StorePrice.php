<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Pricing\Prices\Domain\Price;
use Pricing\Prices\Domain\PriceId;
use Pricing\Prices\Domain\PriceRepository;

final readonly class StorePrice
{
    public function __construct(private PriceRepository $prices) {}

    public function run(Caller $caller, StorePriceInput $input): StoredPriceView
    {
        $price = Price::of(PriceId::new(), $input->amount);
        $this->prices->save($price);

        return StoredPriceView::of($price);
    }
}
