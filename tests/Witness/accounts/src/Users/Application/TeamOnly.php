<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\Role;
use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class TeamOnly implements Guard
{
    public function __construct(private UserRoles $users) {}

    #[Override]
    public function allows(Caller $caller): bool
    {
        return in_array($this->users->roleOf($caller->id), [Role::Team, Role::Admin], true);
    }
}
