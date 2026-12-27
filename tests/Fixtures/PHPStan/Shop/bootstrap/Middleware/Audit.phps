<?php

declare(strict_types=1);

namespace Bootstrap\Middleware;

use App\Users\UserSearch;

final readonly class Audit
{
    public function __construct(private UserSearch $search) {} // want: UserSearch leads to the tables
}
