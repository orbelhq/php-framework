<?php

declare(strict_types=1);

namespace App\Users;

enum UserLevel: string
{
    case Admin = 'admin';

    public static function of(UserService $users): self
    {
        return $users->count() > 1 ? self::Admin : self::from('user');
    }
}
