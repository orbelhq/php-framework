<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;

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

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(int $requestSeconds, ?int $callSeconds, Closure $work): mixed
    {
        $before = [$this->seconds, $this->endOfTheRequest];
        $this->seconds = $callSeconds ?? self::USUAL_SECONDS;
        $this->endOfTheRequest = hrtime(true) + ($requestSeconds - self::SECONDS_TO_ANSWER) * 1_000_000_000;

        try {
            return $work();
        } finally {
            [$this->seconds, $this->endOfTheRequest] = $before;
        }
    }

    /** @return int as `hrtime()` says it */
    public function end(): int
    {
        $now = hrtime(true);

        return $this->endOfTheRequest > $now
            ? min($now + $this->seconds * 1_000_000_000, $this->endOfTheRequest)
            : throw new ServiceUnavailable(
                'The request has no time left to call a service. Give its route more, with ->timeout(…) (P22).',
            );
    }
}
