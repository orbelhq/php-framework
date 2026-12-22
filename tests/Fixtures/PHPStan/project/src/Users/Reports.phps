<?php

declare(strict_types=1);

namespace Shop\Users;

use Shop\Users\Queries\ActiveUsers;

final class Reports
{
    public function name(): string
    {
        return ActiveUsers::class;
    }
}
