<?php

declare(strict_types=1);

namespace App\Users;

interface UserLookup
{
    public function count(): int;
}
