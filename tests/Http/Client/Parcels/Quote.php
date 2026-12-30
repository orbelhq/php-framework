<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client\Parcels;

use Orbel\Domain\ListOf;
use Orbel\Number\Number;
use Orbel\Tests\Validation\Visits\Weight;

final readonly class Quote
{
    /** @param list<Number> $prices */
    public function __construct(
        #[ListOf(Number::class)]
        public array $prices,
        public int $days = 1,
        public string $label = 'standard',
        public ?Weight $weight = null,
    ) {}
}
