<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Observability\Log;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Security\Session\ChosenSessionStore;
use Throwable;

/** @internal */
final readonly class Readiness
{
    public function __construct(private DatabaseCheck $database, private ?ChosenSessionStore $sessionStore) {}

    public function answer(): OutgoingResponse
    {
        try {
            if ($this->database->hasPendingMigrations()) {
                return self::refused('migration_pending', 'The database waits for the word migrate.');
            }

            // The start did not check a database that was silent.
            $this->database->refuseUnsafeServer();
            $this->sessionStore?->refuseChangeOnce();

            return new OutgoingResponse(204);
        } catch (Throwable $error) {
            Log::exception($error);

            return self::refused('service_unavailable', 'The database is not ready.');
        }
    }

    private static function refused(string $code, string $detail): OutgoingResponse
    {
        return new Problem(503, $code, $detail)->response();
    }
}
