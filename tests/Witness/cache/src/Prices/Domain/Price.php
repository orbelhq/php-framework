<?php

declare(strict_types=1);

namespace Pricing\Prices\Domain;

use Orbel\Domain\AggregateRoot;

final class Price extends AggregateRoot
{
    private function __construct(public readonly PriceId $id, public private(set) int $amount) {}

    public static function of(PriceId $id, int $amount): self
    {
        return new self($id, $amount);
    }

    public function changeTo(int $amount): void
    {
        $this->amount = $amount;
    }
}
