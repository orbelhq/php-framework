<?php

declare(strict_types=1);

namespace Pricing\Prices\Infrastructure;

use Orbel\Persistence\Reads;
use Pricing\Prices\Application\DescribedPriceView;
use Pricing\Prices\Application\PriceView;
use Pricing\Prices\Domain\PriceId;

/** Asks the database, and shows it with another reading each time. */
final readonly class PriceReader
{
    public function __construct(private Reads $reads) {}

    public function read(PriceId $priceId): PriceView
    {
        $price = array_first($this->reads->rows('SELECT amount FROM prices WHERE id = ?', $priceId));

        return new PriceView($priceId, $price?->integer('amount') ?? 0, bin2hex(random_bytes(8)));
    }

    public function describe(PriceId $priceId, string $description): DescribedPriceView
    {
        $price = $this->read($priceId);

        return new DescribedPriceView($priceId, $price->amount, $price->reading, $description);
    }
}
