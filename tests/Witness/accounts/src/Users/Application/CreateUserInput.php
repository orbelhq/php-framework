<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\EmailAddress;
use Accounts\Users\Domain\Role;

final class CreateUserInput
{
    public EmailAddress $email;

    public string $password;

    public Role $role;
}
