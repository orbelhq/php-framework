<?php

declare(strict_types=1);

use Acme\Db;
use App\Users\SqlLookup;
use App\Users\UserLookup;
use Orbel\Data\Tables;
use Orbel\Foundation\Application;

return static fn(Application $app): Application => $app
    ->services([UserLookup::class => SqlLookup::class, 'db' => Db::class])
    ->checks(
        static fn(Db $db): int => $db->count(), // want: Acme\Db reaches the tables: what binds
        static fn(Tables $tables): object => $tables->of('App\Users\User'), // want: Orbel\Data\Table
        static fn(UserLookup $lookup): int => $lookup->count(), // want: UserLookup reaches the tables
    );
