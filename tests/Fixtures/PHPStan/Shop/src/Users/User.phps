<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Model;

#[Model]
final readonly class User
{
    public int $id;

    public function ranked(UserRanks $ranks): void {} // want: UserRanks leads to the tables
}
