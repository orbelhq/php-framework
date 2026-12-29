<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;

final class Tariff extends AggregateRoot
{
    /** @param list<Price> $prices */
    public function __construct(
        public readonly TariffId $id,
        #[ListOf(Price::class)]
        public private(set) array $prices,
    ) {}

    /** @param list<Price> $prices */
    public function replacePrices(array $prices): void
    {
        $this->prices = $prices;
    }
}
