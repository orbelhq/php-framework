<?php

declare(strict_types=1);

namespace Payments\Users\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Payments\Users\Domain\User;
use Payments\Users\Domain\UserId;
use Payments\Users\Domain\UserRepository;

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
