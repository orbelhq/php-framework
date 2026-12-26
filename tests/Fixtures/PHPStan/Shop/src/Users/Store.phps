<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

enum Store implements StoreKind
{
    case Main;

    public function clear(Tables $tables): int
    {
        return $tables->database->run('DELETE FROM users');
    }
}
