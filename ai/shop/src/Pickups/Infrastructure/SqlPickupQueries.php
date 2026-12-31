<?php

declare(strict_types=1);

namespace App\Pickups\Infrastructure;

use App\Pickups\Application\PickupQueries;
use App\Pickups\Application\Recipient;
use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlPickupQueries implements PickupQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getRecipient(Caller $caller, PickupId $pickupId): Recipient
    {
        $sql = 'SELECT u.email, p.phone, p.locker, p.collected_at FROM pickups p '
            . 'LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN users u ON u.id = o.customer_id WHERE p.id = ?';

        return $this->reads->get(Recipient::class, $sql, $pickupId);
    }
}
