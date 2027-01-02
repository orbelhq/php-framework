<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Http\Client\CallTime;
use Orbel\Routing\Route;

/**
 * Stops a request that lasts too long, but never in the middle of what its action stores (T15).
 *
 * @internal
 */
final class RouteTime
{
    /** Or the time of the route, when it is longer. */
    private const int MOST_SECONDS_TO_WRITE = 30;

    /** The connection stops waiting before: a statement lasts as long as the longest route at most, 300 seconds. */
    private const int MOST_SECONDS_TO_COMMIT = 310;

    private const int SECONDS_TO_READ_AND_ANSWER = 10;

    private const int SECONDS_TO_ANSWER_A_FAILURE = 1;

    private const int NANOSECONDS = 1_000_000_000;

    private int $routeSeconds = 0;

    private ?int $end = null;

    private int $endOfTheAnswer = 0;

    private ?int $endOfTheWrite = null;

    public function __construct(private readonly CallTime $callTime) {}

    /** What was begun just before the end of the route ends later: a write, its commit, then the answer. */
    public static function mostSecondsOf(Route $route): int
    {
        $write = $route->isInTransaction ? 0 : max($route->timeoutSeconds, self::MOST_SECONDS_TO_WRITE);

        return $route->timeoutSeconds + $write + $route->statementSeconds + self::SECONDS_TO_READ_AND_ANSWER;
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(int $seconds, ?int $callSeconds, Closure $work): mixed
    {
        set_time_limit($seconds);
        $this->routeSeconds = $seconds;
        $this->end = self::in($seconds);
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
        if ($this->end === null || $this->endOfTheWrite !== null) {
            return $work();
        }

        if (self::isOver($this->end)) {
            throw new LogicException(
                'The time of the route is over, so nothing more is stored. Give it more with ->timeout(…) (T15).',
            );
        }

        return $this->write($work);
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function write(Closure $work): mixed
    {
        $this->endOfTheWrite = self::in(max($this->routeSeconds, self::MOST_SECONDS_TO_WRITE));
        $this->applyLimit();

        try {
            $result = $work();
            $this->endOfTheAnswer = max($this->endOfTheAnswer, self::in(self::SECONDS_TO_READ_AND_ANSWER));

            return $result;
        } finally {
            $this->endOfTheWrite = null;
            $this->applyLimit();
        }
    }

    /**
     * What a commit has begun to store is stored, so its caller must not read that nothing is.
     *
     * @param Closure(): void $commit
     */
    public function duringCommit(Closure $commit): void
    {
        // A commit that begins after the last moment gives no more time, or many of them would never end.
        if ($this->end === null || self::isOver($this->endOfTheWrite ?? $this->endOfTheAnswer)) {
            $commit();

            return;
        }

        $begin = hrtime(true);
        set_time_limit(self::MOST_SECONDS_TO_COMMIT);

        try {
            $commit();
            $this->leaveTimeAfterALateCommit($begin);
        } finally {
            $this->applyLimit();
        }
    }

    /** A commit that is not late gives no more time: an action would only need to store often to never end. */
    private function leaveTimeAfterALateCommit(int $begin): void
    {
        $later = self::in(self::SECONDS_TO_READ_AND_ANSWER);

        if ($this->endOfTheWrite !== null) {
            $this->endOfTheWrite = self::isOver($this->endOfTheWrite) ? $later : $this->endOfTheWrite;
        } elseif ($begin < $this->end && self::isOver($this->end)) {
            $this->endOfTheAnswer = $later;
        }
    }

    private function applyLimit(): void
    {
        $left = self::secondsUntil($this->endOfTheWrite ?? $this->endOfTheAnswer);
        set_time_limit(max($left, self::SECONDS_TO_ANSWER_A_FAILURE));
    }

    private static function in(int $seconds): int
    {
        return hrtime(true) + $seconds * self::NANOSECONDS;
    }

    private static function isOver(int $end): bool
    {
        return hrtime(true) >= $end;
    }

    private static function secondsUntil(int $end): int
    {
        return (int) ceil(($end - hrtime(true)) / self::NANOSECONDS);
    }
}
