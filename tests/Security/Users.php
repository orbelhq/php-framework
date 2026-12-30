<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Closure;
use Orbel\Security\UserProvider;
use Override;

/** The users of a project, with their new passwords only. */
final class Users implements UserProvider
{
    /** @var array<string, string> each hash by user */
    public private(set) array $passwords = [];

    /** @param ?Closure(): void $save what the project does with a new password */
    public function __construct(private readonly ?Closure $save = null) {}

    #[Override]
    public function changePassword(string $userId, string $passwordHash): void
    {
        if ($this->save !== null) {
            ($this->save)();
        }

        $this->passwords[$userId] = $passwordHash;
    }
}
