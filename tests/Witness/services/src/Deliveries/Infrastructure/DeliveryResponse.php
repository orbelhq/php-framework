<?php

declare(strict_types=1);

namespace Relay\Deliveries\Infrastructure;

use Orbel\Decimal\Decimal;
use Orbel\Domain\ListOf;

final readonly class DeliveryResponse
{
    /** @param list<LabelResponse> $labels */
    public function __construct(
        public string $trackingNumber,
        public int $grams,
        public ?string $note = null,
        public ?Decimal $price = null,
        public string $currency = 'EUR',
        #[ListOf(LabelResponse::class)]
        public array $labels = [],
    ) {}
}
