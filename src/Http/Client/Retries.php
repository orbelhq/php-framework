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
    private const int SHORTEST_CALL_IN_MICROSECONDS = 1_000_000;

    private const int SHORTEST_WAIT_IN_MICROSECONDS = 50_000;

    private const int LONGEST_WAIT_IN_MICROSECONDS = 250_000;

    /**
     * @param Closure(): bool $isBreakerOpen when the service is not called for now
     * @param int $end as `hrtime()` says it
     */
    public function __construct(private Closure $isBreakerOpen, private int $end) {}

    /** @param Closure(): HttpResponse $call */
    public function run(HttpRequest $request, Closure $call): HttpResponse
    {
        $uncertain = null;

        for ($left = self::MOST; true; --$left) {
            $result = self::resultOf($call);

            if ($result instanceof HttpResponse) {
                return $result;
            }

            // Nobody knows what this call changed, and no later refusal tells it.
            $uncertain ??= $result instanceof ServiceFailed && !$request->onlyReads() ? $result : null;

            if ($left === 0 || !self::isWorthAnotherCall($result) || !$this->wait($result->response)) {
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

    /** @return bool false when another call would not help */
    private function wait(?HttpResponse $response): bool
    {
        $microseconds = self::pause($response);

        if (!$this->isInTime($microseconds) || ($this->isBreakerOpen)()) {
            return false;
        }

        self::sleep(hrtime(true) + $microseconds * 1_000);

        return $this->isStillCalled();
    }

    /** @param int $end as `hrtime()` says it: a signal cuts a pause short */
    private static function sleep(int $end): void
    {
        for ($left = $end - hrtime(true); $left > 0; $left = $end - hrtime(true)) {
            time_nanosleep(intdiv($left, 1_000_000_000), $left % 1_000_000_000);
        }
    }

    private function isInTime(int $microseconds): bool
    {
        return $microseconds + self::SHORTEST_CALL_IN_MICROSECONDS < intdiv($this->end - hrtime(true), 1_000);
    }

    /** Another caller can find that the service does not work during a long wait. */
    private function isStillCalled(): bool
    {
        return !($this->isBreakerOpen)();
    }

    /** By chance when the service asks for nothing, so that all the callers do not come back together. */
    private static function pause(?HttpResponse $response): int
    {
        $seconds = $response?->retryAfter();

        return $seconds === null
            ? random_int(self::SHORTEST_WAIT_IN_MICROSECONDS, self::LONGEST_WAIT_IN_MICROSECONDS)
            : $seconds * 1_000_000;
    }
}
