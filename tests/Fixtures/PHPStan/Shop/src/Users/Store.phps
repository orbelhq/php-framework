<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

enum Store implements StoreKind
{
    case Main;

    public function clear(Database $database): int
    {
        return $database->run('DELETE FROM users');
    }
}
