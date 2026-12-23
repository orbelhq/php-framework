<?php

declare(strict_types=1);

namespace App\Orders;

use App\Users\Users;

final class Project
{
    public function names(): string
    {
        return Users::class;
    }
}
