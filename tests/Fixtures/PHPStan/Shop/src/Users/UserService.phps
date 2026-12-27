<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;
use PDO;
use PDOStatement;

final readonly class UserService
{
    public function __construct(
        private Database $database,
        private PDO $pdo,
        private UserSearch $search,
        private UserLookup $lookup,
    ) {}

    public function statement(): PDOStatement|false
    {
        return $this->pdo->prepare('SELECT 1');
    }

    public function search(): UserSearch
    {
        return $this->search;
    }

    public function count(): int
    {
        return $this->search->count() + rows($this->database) + $this->lookup->count();
    }
}
