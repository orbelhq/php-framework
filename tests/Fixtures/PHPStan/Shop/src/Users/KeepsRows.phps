<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

trait KeepsRows
{
    private function kept(Database $database): int
    {
        return $database->run('DELETE FROM users');
    }
}
