<?php

declare(strict_types=1);

namespace Accounts\Users\Infrastructure;

use Accounts\Users\Domain\User;
use Accounts\Users\Domain\UserId;
use Accounts\Users\Domain\UserRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlUserRepository implements UserRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(UserId $id): User
    {
        return $this->database->get(User::class, 'FROM users WHERE id = ?', $id);
    }

    #[Override]
    public function save(User $user): void
    {
        $this->database->save('users', $user);
    }
}
