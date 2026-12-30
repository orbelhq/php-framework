<?php

declare(strict_types=1);

namespace Accounts\Users\Domain;

use Orbel\Domain\AggregateRoot;

final class User extends AggregateRoot
{
    public function __construct(
        public readonly UserId $id,
        public readonly EmailAddress $email,
        public private(set) string $passwordHash,
        public readonly Role $role,
    ) {}

    public function changePassword(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }
}
