<?php

declare(strict_types=1);

namespace PlainPayments\Users\Domain;

interface UserRepository
{
    public function get(UserId $id): User;

    public function save(User $user): void;
}
