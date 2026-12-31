<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use Orbel\Security\Session\OpenAccess;
use Orbel\Security\UserProvider;
use SensitiveParameter;

/**
 * Saves the password that somebody chooses while signing in, and puts everybody else out (J32, J39).
 *
 * @internal
 */
final readonly class NewPasswords
{
    public function __construct(private UserProvider $users, private OpenAccess $access) {}

    public function save(string $userId, #[SensitiveParameter] string $passwordHash): void
    {
        $this->users->changePassword($userId, $passwordHash);
        $this->access->endAllForNewPassword($userId);
    }
}
