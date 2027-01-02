<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;

/**
 * When a call to a service must end, with the calls that repeat it (B21).
 *
 * @internal
 */
final class CallTime
{
    private const int USUAL_SECONDS = 10;

    /** A call that fails leaves this time to the request, that still has to answer. */
    private const int SECONDS_TO_ANSWER = 1;

    private int $seconds = self::USUAL_SECONDS;

    private int $endOfTheRequest = PHP_INT_MAX;

    public bool $isLimited {
        get => $this->endOfTheRequest !== PHP_INT_MAX;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(int $requestSeconds, ?int $callSeconds, Closure $work): mixed
    {
        $before = [$this->seconds, $this->endOfTheRequest];
        $this->seconds = $callSeconds ?? self::USUAL_SECONDS;
        $this->endOfTheRequest = hrtime(true) + $requestSeconds * 1_000_000_000;

        try {
            return $work();
        } finally {
            [$this->seconds, $this->endOfTheRequest] = $before;
        }
    }

    /**
     * @param ?int $asked the seconds that this call asks for
     * @return int as `hrtime()` says it
     */
    public function end(?int $asked = null): int
    {
        $now = hrtime(true);
        $this->refuseAfterTheRequest($now);
        $endOfTheCalls = $this->endOfTheRequest - self::SECONDS_TO_ANSWER * 1_000_000_000;

        return $endOfTheCalls > $now
            ? min($now + ($asked ?? $this->seconds) * 1_000_000_000, $endOfTheCalls)
            : throw new ServiceUnavailable(
                'No time is left to call a service. Give more to the route or the background work, '
                . 'with ->timeout(…) (P22, F12).',
            );
    }

    /** Only what the action stored lasted longer: this call is a mistake of the code, and waiting changes nothing. */
    private function refuseAfterTheRequest(int $now): void
    {
        if ($now >= $this->endOfTheRequest) {
            throw new LogicException(
                'The time of the route or the background work is over, so nothing more is called. '
                . 'Give it more with ->timeout(…) (T15, F12).',
            );
        }
    }
}
