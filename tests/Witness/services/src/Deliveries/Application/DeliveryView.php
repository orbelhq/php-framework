<?php

declare(strict_types=1);

namespace Relay\Deliveries\Application;

use Orbel\Application\View;
use Orbel\Decimal\Decimal;

final readonly class DeliveryView extends View
{
    public function __construct(
        public string $trackingNumber,
        public int $grams,
        public ?string $note,
        public ?Decimal $price,
        public string $currency,
        public int $labelCount,
    ) {}
}
