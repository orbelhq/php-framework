<?php

declare(strict_types=1);

namespace App\Users;

final class UserRoutes
{
    /** @return list<never> */
    public static function all(?UserSearch $search = null): array // want: UserSearch leads to the tables
    {
        return [];
    }
}
