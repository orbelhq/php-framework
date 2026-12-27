<?php

declare(strict_types=1);

namespace App\Users;

final readonly class UserJobs
{
    public function __construct(private UserService $service, private UserSearch $search) {} // want: UserSearch leads
}
