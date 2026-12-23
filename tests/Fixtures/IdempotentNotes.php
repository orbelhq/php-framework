<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Nyholm\Psr7\Response;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Http\Created;
use Orbel\Routing\Route;
use RuntimeException;

/**
 * An API that writes a note once per `Idempotency-Key`, over the tables of a test.
 */
final class IdempotentNotes
{
    public const string TABLE = <<<'SQL'
        CREATE TABLE idempotency_keys (
            id VARCHAR(64) PRIMARY KEY,
            fingerprint VARCHAR(64) NOT NULL,
            owner VARCHAR(32) NOT NULL,
            response TEXT NOT NULL,
            expires_at BIGINT NOT NULL
        )
        SQL;

    /**
     * @param (Closure(): mixed)|null $before runs in the handler, before its write
     * @param array<string, string> $settings
     */
    public static function on(Database $database, ?Closure $before = null, array $settings = []): Application
    {
        $app = Api::with(['APP_DEBUG' => 'true'] + $settings);
        $app->container->instance(Database::class, $database);

        return $app->routes(self::routes(static function () use ($database, $before): Created {
            if ($before !== null) {
                $before();
            }

            $database->run("INSERT INTO notes (title) VALUES ('Read')");
            $id = self::count($database);

            return new Created(Draft::number($id)->etag($id));
        }));
    }

    /**
     * @param Closure(): Created $write
     *
     * @return list<Route>
     */
    private static function routes(Closure $write): array
    {
        return [
            Route::post('/notes', $write)->returns(Draft::class)->idempotent(),
            Route::patch('/notes', $write)->returns(Draft::class)->idempotent(),
            Route::post('/failures', static function () use ($write): never {
                $write();

                throw new RuntimeException('The disk is full.');
            })->idempotent(),
            Route::post('/outages', static function () use ($write): Response {
                $write();

                return new Response(503, ['X-Why' => 'outage'], 'Later');
            })->idempotent(),
        ];
    }

    public static function count(Database $database): int
    {
        $count = $database->select('SELECT COUNT(*) AS notes FROM notes')[0]['notes'] ?? 0;

        return is_numeric($count) ? (int) $count : 0;
    }
}
