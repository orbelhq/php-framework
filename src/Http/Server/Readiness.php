<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Security\ChosenSessionStore;
use Throwable;

/** @internal */
final readonly class Readiness
{
    public function __construct(private DatabaseCheck $database, private ?ChosenSessionStore $sessionStore) {}

    public function outcome(): Outcome
    {
        try {
            if ($this->database->hasPendingMigrations()) {
                return self::refused('migration_pending', 'The database waits for the word migrate.');
            }

            // The start did not check a database that was silent.
            $this->database->refuseUnsafeServer();
            $this->sessionStore?->refuseChangeOnce();

            return new Outcome(new Response(204));
        } catch (Throwable $error) {
            Log::exception($error);

            return self::refused('service_unavailable', 'The database is not ready.');
        }
    }

    private static function refused(string $code, string $detail): Outcome
    {
        return new Outcome(new Problem(503, $code, $detail)->response());
    }
}
