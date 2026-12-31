<?php

declare(strict_types=1);

namespace PlainPayments\Users\Domain;

use Orbel\Domain\AggregateRoot;

final class User extends AggregateRoot
{
    public function __construct(public readonly UserId $id, public private(set) Role $role) {}

    public function changeRole(Role $role): void
    {
        $this->role = $role;
    }
}
