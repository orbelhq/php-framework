<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use PDO;

final class UsersTest
{
    public function name(): string
    {
        return PDO::class;
    }
}
