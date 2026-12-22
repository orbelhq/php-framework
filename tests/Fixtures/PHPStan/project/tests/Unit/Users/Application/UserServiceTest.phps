<?php

declare(strict_types=1);

namespace Tests\Unit\Users\Application;

use PDO;
use Tests\Unit\Users\UserRows;

final class UserServiceTest
{
    public function names(): string
    {
        return PDO::class . UserRows::class;
    }
}
