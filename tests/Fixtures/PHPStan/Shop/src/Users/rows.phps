<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

function rows(Tables $tables): int
{
    return $tables->database->run('DELETE FROM users');
}

function doubled(int $number): int
{
    return 2 * $number;
}
