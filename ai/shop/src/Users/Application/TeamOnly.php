<?php

declare(strict_types=1);

namespace App\Users\Application;

use App\Users\Domain\Role;
use App\Users\Domain\UserRepository;
use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class TeamOnly implements Guard
{
    public function __construct(private UserRepository $users) {}

    #[Override]
    public function allows(Caller $caller): bool
    {
        return $this->users->hasRole($caller->id, Role::Team);
    }
}
