<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Pricing\Prices\Domain\PriceId;

interface PriceQueries
{
    public function getPrice(Caller $caller, PriceId $priceId): PriceView;

    public function getBriefReading(Caller $caller, PriceId $priceId): PriceView;

    public function getLongReading(Caller $caller, PriceId $priceId): PriceView;

    public function getSlowReading(Caller $caller, PriceId $priceId): PriceView;

    public function getLargeReading(Caller $caller, PriceId $priceId): DescribedPriceView;

    public function getOversizedReading(Caller $caller, PriceId $priceId): DescribedPriceView;
}
