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
    public function changePassword(string $userId, string $passwordHash): void
    {
        $this->hashes[$userId] = $passwordHash;
    }
}
