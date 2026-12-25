<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Throwable;

/**
 * Closes a connection to PostgreSQL that work leaves before the end of the answer: with an error, or as PHP stops, at
 * its limit of time or of memory or at an `exit()`, which no `catch` sees. PHP would wait for that end to free it.
 *
 * It keeps the connection meanwhile, for PHP not to free it first. PHP waits for one answer at a time, and forgets no
 * function that it is told to call as it stops: one is registered for all the connections.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresExit
{
    private static ?PostgresLink $awaited = null;

    private static bool $isRegistered = false;

    /**
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public static function during(PostgresLink $link, Closure $work): mixed
    {
        self::register();
        self::$awaited = $link;

        try {
            return $work();
        } catch (Throwable $error) {
            $link->close();

            throw $error;
        } finally {
            self::$awaited = null;
        }
    }

    private static function register(): void
    {
        if (!self::$isRegistered) {
            self::$isRegistered = true;
            register_shutdown_function(static fn() => self::$awaited?->close());
        }
    }
}
