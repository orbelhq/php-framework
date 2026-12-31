<?php

declare(strict_types=1);

namespace Payments\Users\Infrastructure;

use Orbel\Persistence\Reads;
use Override;
use Payments\Users\Application\UserRoles;
use Payments\Users\Domain\Role;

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
