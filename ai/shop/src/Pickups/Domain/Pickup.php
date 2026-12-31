<?php

declare(strict_types=1);

namespace App\Pickups\Domain;

use App\Pickups\Domain\Events\PickupPrepared;
use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;

final class Pickup extends AggregateRoot
{
    private function __construct(
        public readonly PickupId $id,
        public readonly OrderId $orderId,
        public readonly string $locker,
        public readonly PhoneNumber $phone,
        public private(set) ?DateTimeImmutable $collectedAt,
    ) {}

    public static function prepare(PickupId $id, OrderId $orderId, string $locker, PhoneNumber $phone): self
    {
        $pickup = new self($id, $orderId, $locker, $phone, null);
        $pickup->record(new PickupPrepared($id));

        return $pickup;
    }

    public function collect(DateTimeImmutable $now): void
    {
        $this->collectedAt ??= $now;
    }
}
