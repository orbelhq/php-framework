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

    /** @var array<string, string> by user */
    private array $emails = [];

    /** @param ?Closure(): void $save what the project does with a new password */
    public function __construct(private readonly ?Closure $save = null) {}

    #[Override]
    public function findByEmail(string $email): ?string
    {
        return array_find_key($this->emails, static fn(string $one): bool => $one === $email);
    }

    #[Override]
    public function getEmail(string $userId): ?string
    {
        return $this->emails[$userId] ?? null;
    }

    #[Override]
    public function hasPassword(string $userId): bool
    {
        return isset($this->passwords[$userId]);
    }

    #[Override]
    public function checkCanSignIn(string $userId): void {}

    #[Override]
    public function changePassword(string $userId, string $passwordHash): void
    {
        if ($this->save !== null) {
            ($this->save)();
        }

        $this->passwords[$userId] = $passwordHash;
    }

    #[Override]
    public function changeEmail(string $userId, string $email): void
    {
        $this->emails[$userId] = $email;
    }
}
