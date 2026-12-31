<?php

declare(strict_types=1);

namespace Bookshop\Buyers\Infrastructure;

use LogicException;
use Orbel\Security\UserProvider;
use Override;

final readonly class SqlUserProvider implements UserProvider
{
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
        throw new LogicException('Each test puts another one in this place.');
    }

    #[Override]
    public function changeEmail(string $userId, string $email): void {}
}
