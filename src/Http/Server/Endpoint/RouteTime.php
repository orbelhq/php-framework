<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Http\Client\CallTime;

/**
 * Stops a request that lasts too long, but never in the middle of what its action stores (T15).
 *
 * @internal
 */
final class RouteTime
{
    /** For code that never ends: one statement can already last as long as the longest route, 300 seconds. */
    private const int MOST_SECONDS_TO_WRITE = 310;

    private const int SECONDS_TO_READ_AND_ANSWER = 10;

    private const int SECONDS_TO_ANSWER_A_FAILURE = 1;

    private ?int $end = null;

    private int $endOfTheAnswer = 0;

    private bool $isWriting = false;

    public function __construct(private readonly CallTime $callTime) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(int $seconds, ?int $callSeconds, Closure $work): mixed
    {
        set_time_limit($seconds);
        $this->end = hrtime(true) + $seconds * 1_000_000_000;
        $this->endOfTheAnswer = $this->end;

        try {
            return $this->callTime->during($seconds, $callSeconds, $work);
        } finally {
            $this->end = null;
        }
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function duringWrite(Closure $work): mixed
    {
        // A job has its own limit, and a `run` inside of another one is refused.
        return $this->end === null || $this->isWriting ? $work() : $this->writeBefore($this->end, $work);
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function writeBefore(int $end, Closure $work): mixed
    {
        if (self::secondsUntil($end) <= 0) {
            throw new LogicException(
                'The time of the route is over, so nothing more is stored. Give it more with ->timeout(…) (T15).',
            );
        }

        set_time_limit(self::secondsUntil($end) + self::MOST_SECONDS_TO_WRITE);
        $this->isWriting = true;

        try {
            $result = $work();
            $this->endOfTheAnswer = max($end, hrtime(true) + self::SECONDS_TO_READ_AND_ANSWER * 1_000_000_000);

            return $result;
        } finally {
            $this->isWriting = false;
            set_time_limit(max(self::secondsUntil($this->endOfTheAnswer), self::SECONDS_TO_ANSWER_A_FAILURE));
        }
    }

    private static function secondsUntil(int $end): int
    {
        return (int) ceil(($end - hrtime(true)) / 1_000_000_000);
    }
}
