<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\OrderId;
use App\Pickups\Domain\PickupId;
use DateTimeImmutable;
use Orbel\Application\View;

final readonly class PickupView extends View
{
    public function __construct(
        public PickupId $id,
        public OrderId $orderId,
        public string $locker,
        public ?DateTimeImmutable $collectedAt,
    ) {}
}
