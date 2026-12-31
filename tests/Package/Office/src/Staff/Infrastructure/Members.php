<?php

declare(strict_types=1);

namespace Office\Staff\Infrastructure;

use Office\Staff\Domain\Errors\SuspendedMember;
use Orbel\Security\UserProvider;
use Override;

/** Ada works here, and is suspended. */
final readonly class Members implements UserProvider
{
    #[Override]
    public function findByEmail(string $email): ?string
    {
        return $email === $this->getEmail('ada') ? 'ada' : null;
    }

    #[Override]
    public function getEmail(string $userId): ?string
    {
        return $userId === 'ada' ? 'ada@example.com' : null;
    }

    #[Override]
    public function hasPassword(string $userId): bool
    {
        return $userId === 'ada';
    }

    #[Override]
    public function checkCanSignIn(string $userId): void
    {
        throw new SuspendedMember();
    }

    #[Override]
    public function changePassword(string $userId, string $passwordHash): void {}

    #[Override]
    public function changeEmail(string $userId, string $email): void {}
}
