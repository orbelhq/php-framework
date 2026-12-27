<?php

declare(strict_types=1);

namespace Tests;

use App\Users\UserSearch;

final readonly class UsersTest
{
    public function __construct(private UserSearch $search) {}
}
