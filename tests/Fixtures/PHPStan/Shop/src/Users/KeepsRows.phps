<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

trait KeepsRows
{
    private function kept(Tables $tables): int
    {
        return $tables->database->run('DELETE FROM users');
    }
}
