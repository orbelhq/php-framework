<?php

declare(strict_types=1);

namespace App\Pickups\Infrastructure;

use App\Pickups\Domain\Pickup;
use App\Pickups\Domain\PickupId;
use App\Pickups\Domain\PickupRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlPickupRepository implements PickupRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getAny(PickupId $id): Pickup
    {
        return $this->database->get(Pickup::class, 'FROM pickups WHERE id = ?', $id);
    }

    #[Override]
    public function save(Pickup $pickup): void
    {
        $this->database->save('pickups', $pickup);
    }
}
