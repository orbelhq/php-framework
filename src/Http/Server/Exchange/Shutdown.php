<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

/**
 * After the 25 seconds of `grace_period`, FrankenPHP only tells the threads that wait for a request.
 * They tell the ones that still work.
 *
 * @internal
 */
final readonly class Shutdown
{
    private const string KEY = 'orbel:stopping';

    /** Then the program has ended, or it only started its threads again. */
    private const int SECONDS = 60;

    public function begin(): void
    {
        apcu_store(self::KEY, true, self::SECONDS);
    }

    public function hasBegun(): bool
    {
        return apcu_exists(self::KEY);
    }
}
