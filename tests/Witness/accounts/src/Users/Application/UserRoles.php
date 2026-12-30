<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\Role;

interface UserRoles
{
    public function roleOf(string $userId): ?Role;
}
