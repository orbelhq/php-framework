<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use PlainPayments\Users\Domain\Role;

interface UserRoles
{
    public function roleOf(string $userId): ?Role;
}
