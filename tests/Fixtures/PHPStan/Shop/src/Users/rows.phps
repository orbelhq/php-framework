<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

function rows(Database $database): int
{
    return $database->run('DELETE FROM users');
}

function doubled(int $number): int
{
    return 2 * $number;
}
