<?php

declare(strict_types=1);

namespace App\Users;

trait RowsService
{
    public function all(UserSearch $search): int
    {
        return $search->count();
    }
}
