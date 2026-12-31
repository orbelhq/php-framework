<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Payments\Users\Domain\Role;

interface UserRoles
{
    public function roleOf(string $userId): ?Role;
}
