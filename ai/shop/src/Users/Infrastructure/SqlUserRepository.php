<?php

declare(strict_types=1);

namespace App\Users\Infrastructure;

use App\Users\Domain\Role;
use App\Users\Domain\User;
use App\Users\Domain\UserId;
use App\Users\Domain\UserRepository;
use Orbel\Persistence\Database;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlUserRepository implements UserRepository
{
    public function __construct(private Database $database, private Reads $reads) {}

    #[Override]
    public function get(UserId $id): User
    {
        return $this->database->get(User::class, 'FROM users WHERE id = ?', $id);
    }

    #[Override]
    public function hasRole(string $userId, Role $role): bool
    {
        $sql = 'SELECT id FROM users WHERE id = ? AND role = ? AND is_suspended = ?';

        return $this->reads->rows($sql, $userId, $role, false) !== [];
    }

    #[Override]
    public function save(User $user): void
    {
        $this->database->save('users', $user);
    }
}
