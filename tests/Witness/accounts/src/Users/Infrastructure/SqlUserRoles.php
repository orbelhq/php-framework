<?php

declare(strict_types=1);

namespace Accounts\Users\Infrastructure;

use Accounts\Users\Application\UserRoles;
use Accounts\Users\Domain\Role;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlUserRoles implements UserRoles
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function roleOf(string $userId): ?Role
    {
        $rows = $this->reads->rows('SELECT role FROM users WHERE id = ?', $userId);

        return $rows === [] ? null : Role::from($rows[0]->text('role'));
    }
}
