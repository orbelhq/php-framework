<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

/**
 * Stops calling a service that does not work, for all the threads of this server (B24).
 *
 * @internal
 */
final readonly class Breaker
{
    private const int FAILURES = 5;

    /** The memory of the server has a fixed size, so it forgets a service that nobody calls any more. */
    private const int SECONDS_TO_REMEMBER = 3_600;

    public function __construct(private int $secondsOfAPause = 30) {}

    /** After a pause, one call goes through to try: in the same step, it starts the next pause for the others. */
    public function letThrough(string $service): void
    {
        if (!$this->isOpen($service) || $this->startPause($service)) {
            return;
        }

        $end = apcu_fetch("orbel:pause:{$service}");
        $secondsLeft = is_int($end) ? max(1, $end - time()) : 1;

        throw new ServiceUnavailable(
            "{$service} does not work. It is not called for now.",
            retryAfter: $secondsLeft,
            isPaused: true,
        );
    }

    public function isOpen(string $service): bool
    {
        // APCu is off in a terminal, where an action runs alone.
        $failures = apcu_fetch("orbel:failures:{$service}");

        return is_int($failures) && $failures >= self::FAILURES;
    }

    public function noteFailure(string $service): void
    {
        $failures = apcu_inc("orbel:failures:{$service}", ttl: self::SECONDS_TO_REMEMBER);

        if (!is_int($failures) || $failures < self::FAILURES) {
            return;
        }

        // Adding one does not make the memory last longer.
        apcu_store("orbel:failures:{$service}", $failures, self::SECONDS_TO_REMEMBER);
        $this->startPause($service);
    }

    public function noteAnswer(string $service): void
    {
        apcu_delete(["orbel:failures:{$service}", "orbel:pause:{$service}"]);
    }

    /** @return bool false when a pause already runs: a call that fails late does not make it longer */
    private function startPause(string $service): bool
    {
        return apcu_add("orbel:pause:{$service}", time() + $this->secondsOfAPause, $this->secondsOfAPause);
    }
}
