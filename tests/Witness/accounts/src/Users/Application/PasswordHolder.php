<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

final readonly class PasswordHolder
{
    public function __construct(public string $id, public string $passwordHash) {}
}
