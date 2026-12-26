<?php

declare(strict_types=1);

use App\Users\UserRoutes;
use App\Users\UserSearch;
use Orbel\Foundation\Application;

return static fn(Application $app): Application => $app
    ->services([UserSearch::class => UserSearch::class]) // want: UserSearch leads to the tables
    ->version(1, UserRoutes::all());
