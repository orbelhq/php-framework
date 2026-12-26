<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;

class UserSearch
{
    public function __construct(public Tables $tables) {}

    public function count(): int
    {
        return $this->tables->database->run('DELETE FROM users');
    }
}
