<?php

declare(strict_types=1);

namespace Bookshop\Buyers\Infrastructure;

use LogicException;
use Orbel\Security\UserProvider;
use Override;

final readonly class SqlUserProvider implements UserProvider
{
    #[Override]
    public function changePassword(string $userId, string $passwordHash): void
    {
        throw new LogicException('Each test puts another one in this place.');
    }
}
