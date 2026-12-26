<?php

declare(strict_types=1);

namespace App\Posts;

use App\Sql;
use App\Users\UserSearch;
use App\Users\UserService;

final readonly class PostService
{
    public function __construct(private UserService $users, private Sql $sql) {}

    public function count(UserSearch $search): int // want: UserSearch leads to the tables of App\Users
    {
        return $this->users->search()->count() + $this->sql->count(); // want: UserSearch leads to the tables of
    }
}
