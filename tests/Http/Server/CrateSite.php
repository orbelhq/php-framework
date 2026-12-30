<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Cache\RedisClient;
use Orbel\Persistence\Row;
use Orbel\Routing\Route;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Depot\AddCrate;
use Orbel\Tests\Routing\Depot\RelabelCrate;
use Orbel\Tests\Routing\Depot\RemoveCrate;

final readonly class CrateSite
{
    public static function on(TestDatabase $base, ?RedisClient $redis = null): Site
    {
        return new Site(static fn(): array => [
            Route::post('/v1/crates', AddCrate::class, 201)->public()->etag('version'),
            Route::patch('/v1/crates/{crateId}', RelabelCrate::class)->public()->etag('version'),
            Route::delete('/v1/crates/{crateId}', RemoveCrate::class)->public(),
        ], database: $base, redis: $redis);
    }

    /** @return list<string> */
    public static function labels(TestDatabase $base): array
    {
        $crates = $base->reads()->rows('SELECT label FROM crates ORDER BY label');

        return array_map(static fn(Row $row): string => $row->text('label'), $crates);
    }
}
