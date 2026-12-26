<?php

declare(strict_types=1);

namespace App\Orders;

use App\Orders\Domain\Orders;
use App\Orders\Infrastructure\SqlOrders;
use App\Users\UserSearch;
use Orbel\Database\Database;
use Orbel\Data\Tables;
use Orbel\Foundation\Application;

final class OrderModule
{
    public static function register(Application $app): Application
    {
        return $app->services([
            Orders::class => SqlOrders::class,
            'other' => static fn(Tables $tables): Orders => new SqlOrders($tables),
            'built' => static fn(Tables $tables): Orders => SqlOrders::on($tables->replica()),
            'second' => static fn(): Database => Database::open('sqlite::memory:', '')->replica(),
            'hidden' => static fn(Tables $tables): object => SqlOrders::hidden($tables), // want: SqlOrders reaches
            'total' => static fn(): int => SqlOrders::total(), // want: SqlOrders reaches the tables: what binds
            'named' => static function (): int {
                $class = SqlOrders::class;

                return $class::total(); // want: SqlOrders reaches the tables
            },
            'find' => static fn(SqlOrders $orders): object => $orders->find(1), // want: SqlOrders reaches the tables
            'port' => static fn(Orders $orders): object => $orders->find(1), // want: Orders reaches the tables
            'raw' => static fn(Tables $tables): Database => $tables->database, // want: Orbel\Data\Tables reaches
            'safe' => static fn(?Tables $tables): ?Database => $tables?->database, // want: Orbel\Data\Tables reaches
            'maybe' => static fn(?Database $database): ?int => $database?->lastId(), // want: Database reaches
            'other domain' => UserSearch::class, // want: UserSearch leads to the tables of App\Users
            'open' => static fn(): object => $app->service('PDO'), // want: PDO reaches the tables
        ]);
    }
}
