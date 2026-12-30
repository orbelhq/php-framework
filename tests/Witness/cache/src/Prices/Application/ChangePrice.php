<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Pricing\Prices\Domain\PriceId;
use Pricing\Prices\Domain\PriceRepository;

final readonly class ChangePrice
{
    public function __construct(private PriceRepository $prices) {}

    public function run(Caller $caller, PriceId $priceId, ChangePriceInput $input): void
    {
        $price = $this->prices->get($priceId);
        $price->changeTo($input->amount);
        $this->prices->save($price);
        sleep($input->seconds);
    }
}
