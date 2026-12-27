<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;

class UserSearch
{
    public function __construct(public Database $database) {}

    public function count(): int
    {
        return $this->database->run('DELETE FROM users');
    }
}
