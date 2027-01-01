<?php

declare(strict_types=1);

namespace Orbel\Jobs\Execution;

use DateTimeImmutable;
use Orbel\Domain\Error\DomainError;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Jobs\Events\UnreadableEvent;
use Orbel\Lock\LockTaken;
use Orbel\Persistence\NotFound;
use Throwable;

/**
 * Says when a job that did not succeed is tried again (F9, F10, R3).
 *
 * @internal
 */
final readonly class RetryPolicy
{
    private const int MOST_RETRIES = 15;

    private const int LONGEST_WAIT_IN_SECONDS = 129_600;

    private const int WAIT_FOR_A_LOCK_IN_MILLISECONDS = 1_000;

    /** The service understood the request, and refuses it each time. */
    private const array FAULTY_REQUESTS = [400, 422];

    public static function of(Job $job, Throwable $error, DateTimeImmutable $now): NextAttempt
    {
        $age = $now->getTimestamp() - $job->attempt->firstAt->getTimestamp();

        return match (true) {
            $error instanceof JobInterrupted => NextAttempt::postponed(0),
            self::isHopeless($error), $age >= self::LONGEST_WAIT_IN_SECONDS => NextAttempt::setAside(),
            $error instanceof LockTaken => NextAttempt::postponed(self::WAIT_FOR_A_LOCK_IN_MILLISECONDS),
            $error instanceof ServiceUnavailable && $error->isPaused
                => NextAttempt::postponed($error->retryAfter * random_int(1_000, 1_200)),
            $job->attempt->failures >= self::MOST_RETRIES => NextAttempt::setAside(),
            default => NextAttempt::afterAFailure(max(
                self::usualWait($job),
                min(self::secondsAsked($error), self::LONGEST_WAIT_IN_SECONDS - $age) * 1_000,
            )),
        };
    }

    /**
     * Less than one second, 11, 57, up to 10 hours, and less than a day and a half in all. A part is left to chance, so
     * that a service that comes back does not receive everything at once.
     */
    private static function usualWait(Job $job): int
    {
        return ($job->attempt->failures + 1) ** 4 * random_int(550, 700);
    }

    private static function secondsAsked(Throwable $error): int
    {
        $response = $error instanceof ServiceFailed || $error instanceof ServiceUnavailable ? $error->response : null;

        return $response?->retryAfter() ?? 0;
    }

    /** @return bool whether another try would end in the same way */
    public static function isHopeless(Throwable $error): bool
    {
        return $error instanceof DomainError
            || $error instanceof NotFound
            || $error instanceof UnreadableEvent
            || $error instanceof DeadlyJob
            || ($error instanceof ServiceFailed
                && ($error->isForGood || in_array($error->response?->status, self::FAULTY_REQUESTS, true)));
    }
}
