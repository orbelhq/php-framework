<?php

declare(strict_types=1);

namespace App\Users\Domain;

interface UserRepository
{
    public function get(UserId $id): User;

    public function hasRole(string $userId, Role $role): bool;

    public function save(User $user): void;
}
