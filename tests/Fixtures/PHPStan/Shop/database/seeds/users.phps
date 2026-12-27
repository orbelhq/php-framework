<?php

declare(strict_types=1);

use App\Users\UserSearch;
use App\Users\UserService;
use Orbel\Data\Seeder;

return static function (Seeder $seeder, UserService $users, UserSearch $search): void { // want: UserSearch leads
    $seeder->add('users', 1, static fn(): int => $users->count());
};
