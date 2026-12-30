<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Pricing\Prices\Domain\Errors\PriceRefused;
use Pricing\Prices\Domain\PriceId;
use Pricing\Prices\Domain\PriceRepository;

final readonly class RefusePrice
{
    public function __construct(private PriceRepository $prices) {}

    public function run(Caller $caller, PriceId $priceId, StorePriceInput $input): void
    {
        $price = $this->prices->get($priceId);
        $before = $price->amount;
        $price->changeTo($input->amount);
        $this->prices->save($price);
        PriceRefused::when($price->amount !== $before);
    }
}
