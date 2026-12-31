<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Security\UserProvider;
use Override;

final class KnownPasswords implements UserProvider
{
    /** @var array<string, string> by user */
    public private(set) array $hashes = [];

    #[Override]
    public function findByEmail(string $email): ?string
    {
        return null;
    }

    #[Override]
    public function getEmail(string $userId): ?string
    {
        return null;
    }

    #[Override]
    public function hasPassword(string $userId): bool
    {
        return false;
    }

    #[Override]
    public function checkCanSignIn(string $userId): void {}

    #[Override]
    public function changePassword(string $userId, string $passwordHash): void
    {
        $this->hashes[$userId] = $passwordHash;
    }

    #[Override]
    public function changeEmail(string $userId, string $email): void {}
}
