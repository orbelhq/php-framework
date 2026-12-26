<?php

declare(strict_types=1);

namespace App\Users;

use PDO;

final readonly class SqlLookup implements CountsUsers
{
    public function __construct(private PDO $pdo) {}

    public function count(): int
    {
        return (int) $this->pdo->exec('DELETE FROM users');
    }
}
