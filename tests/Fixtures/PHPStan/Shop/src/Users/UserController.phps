<?php

declare(strict_types=1);

namespace App\Users;

use Acme\Clock;
use Acme\Db;
use Acme\Pool;
use App\Sql;
use Orbel\Foundation\Application;

final readonly class UserController
{
    use KeepsRows; // want: KeepsRows leads to the tables
    use RowsService; // want: RowsService leads to the tables

    public function __construct(
        private UserService $service,
        private Application $app,
        private UserSearch $search, // want: UserSearch leads to the tables
        private UserRanks $ranks, // want: UserRanks leads to the tables
        private UserLookup $lookup, // want: UserLookup leads to the tables
        private CountsUsers $counts, // want: CountsUsers leads to the tables
        private SqlLookup $sql, // want: SqlLookup leads to the tables
        private Sql $shared, // want: App\Sql leads to the tables
        private Db $db, // want: Acme\Db reaches the tables
        private Pool $pool, // want: Acme\Pool reaches the tables
        private Clock $clock,
    ) {}

    public function show(UserLevel $level): int
    {
        $table = $this->service->table(); // want: Orbel\Data\Table reaches the tables
        $table->find(1); // want: Orbel\Data\Table reaches the tables
        $this->app->service('Orbel\Data\Tables'); // want: Orbel\Data\Tables reaches the tables
        $connect = 'pg_connect';
        $connect('host=db'); // want: PgSql\Connection reaches the tables

        $held = [$this->service->table()]; // want: Orbel\Data\Table reaches the tables

        return doubled($this->clock->now() + $this->service->count()) + count($held); // want: Orbel\Data\Table reaches
    }

    public function list(): int
    {
        return rows( // want: App\Users\rows() leads to the tables
            $this->app->service('Orbel\Data\Tables'), // want: Orbel\Data\Tables reaches the tables
        );
    }

    public function ranks(): int
    {
        $other = new class ($this->service) {
            public function __construct(private UserService $service) {}

            public function count(): int
            {
                return $this->service->search()->count(); // want: UserSearch leads to the tables
            }
        };

        return $other->count();
    }
}
