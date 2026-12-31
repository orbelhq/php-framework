<?php

declare(strict_types=1);

namespace App\Users\Application;

use App\Users\Domain\Role;
use App\Users\Domain\UserEmail;

final class CreateUserInput
{
    public UserEmail $email;

    public Role $role = Role::Member;
}
