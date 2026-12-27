<?php

declare(strict_types=1);

namespace Acme;

use PDO;

final class Db
{
    private ?PDO $pdo = null;

    public function count(): int
    {
        return (int) $this->pdo?->exec('DELETE FROM users');
    }
}
