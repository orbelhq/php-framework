<?php

declare(strict_types=1);

namespace Pricing\Prices\Domain;

interface PriceRepository
{
    public function get(PriceId $id): Price;

    public function save(Price $price): void;
}
