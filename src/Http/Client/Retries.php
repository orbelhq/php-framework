<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

/**
 * Sends a call again when it can work a moment later (B22).
 *
 * @internal
 */
final readonly class Retries
{
    private const int MOST = 2;

    private const array WORTH_ANOTHER_CALL = [429, 502, 503, 504];

    /** The next call needs this time to be useful. */
    private const int SHORTEST_CALL_IN_NANOSECONDS = 1_000_000_000;

    private const int SHORTEST_WAIT_IN_MICROSECONDS = 50_000;

    private const int LONGEST_WAIT_IN_MICROSECONDS = 250_000;

    /**
     * @param Closure(): bool $isBreakerOpen when the service is not called for now
     * @param int $end as `hrtime()` says it
     */
    public function __construct(private Closure $isBreakerOpen, private int $end) {}

    /** @param Closure(): HttpResponse $call */
    public function run(Closure $call): HttpResponse
    {
        $uncertain = null;

        for ($left = self::MOST; true; --$left) {
            $result = self::resultOf($call);

            if ($result instanceof HttpResponse) {
                return $result;
            }

            // Nobody knows what this call did, and no later answer tells it.
            $uncertain ??= $result instanceof ServiceFailed ? $result : null;

            if ($left === 0 || !self::isWorthAnotherCall($result) || !$this->wait()) {
                throw $uncertain ?? $result;
            }
        }
    }

    /** @param Closure(): HttpResponse $call */
    private static function resultOf(Closure $call): HttpResponse|ServiceFailed|ServiceUnavailable
    {
        try {
            return $call();
        } catch (ServiceFailed|ServiceUnavailable $error) {
            return $error;
        }
    }

    private static function isWorthAnotherCall(ServiceFailed|ServiceUnavailable $error): bool
    {
        return $error->response === null
            ? $error instanceof ServiceUnavailable
            : in_array($error->response->status, self::WORTH_ANOTHER_CALL, true);
    }

    /** By chance, so that all the callers do not come back together. */
    private function wait(): bool
    {
        $microseconds = random_int(self::SHORTEST_WAIT_IN_MICROSECONDS, self::LONGEST_WAIT_IN_MICROSECONDS);
        $isInTime = hrtime(true) + $microseconds * 1_000 + self::SHORTEST_CALL_IN_NANOSECONDS < $this->end;

        if (!$isInTime || ($this->isBreakerOpen)()) {
            return false;
        }

        usleep($microseconds);

        return true;
    }
}
