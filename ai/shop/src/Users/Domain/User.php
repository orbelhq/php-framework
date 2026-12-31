<?php

declare(strict_types=1);

namespace App\Users\Domain;

use Orbel\Domain\AggregateRoot;

final class User extends AggregateRoot
{
    private function __construct(
        public readonly UserId $id,
        public readonly UserEmail $email,
        public readonly Role $role,
        public private(set) bool $isSuspended,
    ) {}

    public static function create(UserId $id, UserEmail $email, Role $role): self
    {
        return new self($id, $email, $role, isSuspended: false);
    }

    public function suspend(): void
    {
        $this->isSuspended = true;
    }
}
