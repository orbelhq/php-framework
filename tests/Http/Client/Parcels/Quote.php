<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client\Parcels;

use Orbel\Decimal\Decimal;
use Orbel\Domain\ListOf;
use Orbel\Tests\Validation\Visits\Weight;

final readonly class Quote
{
    /** @param list<Decimal> $prices */
    public function __construct(
        #[ListOf(Decimal::class)]
        public array $prices,
        public int $days = 1,
        public string $label = 'standard',
        public ?Weight $weight = null,
    ) {}
}
