<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\Role;
use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class AdminOnly implements Guard
{
    public function __construct(private UserRoles $users) {}

    #[Override]
    public function allows(Caller $caller): bool
    {
        return $this->users->roleOf($caller->id) === Role::Admin;
    }
}
