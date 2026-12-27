<?php

declare(strict_types=1);

namespace App\Users;

final readonly class UserRanks
{
    public function __construct(private UserSearch $search) {}

    public function first(): int
    {
        return $this->search->count();
    }
}
