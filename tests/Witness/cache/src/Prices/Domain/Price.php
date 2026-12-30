<?php

declare(strict_types=1);

namespace Pricing\Prices\Domain;

use Orbel\Domain\AggregateRoot;

final class Price extends AggregateRoot
{
    private function __construct(public readonly PriceId $id, public private(set) int $amount) {}

    public static function of(int $amount): self
    {
        return new self(PriceId::new(), $amount);
    }

    public function changeTo(int $amount): void
    {
        $this->amount = $amount;
    }
}
