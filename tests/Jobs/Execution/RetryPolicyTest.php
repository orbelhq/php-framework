<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Execution;

use DateTimeImmutable;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Jobs\Events\UnreadableEvent;
use Orbel\Jobs\Execution\DeadlyJob;
use Orbel\Jobs\Execution\Job;
use Orbel\Jobs\Execution\JobInterrupted;
use Orbel\Jobs\Execution\JobTimedOut;
use Orbel\Jobs\Execution\NextAttempt;
use Orbel\Jobs\Execution\RetryPolicy;
use Orbel\Lock\LockTaken;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Row;
use Orbel\Tests\Jobs\Bakery\BreadIsStale;
use Orbel\Tests\Jobs\Bakery\SellBread;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class RetryPolicyTest extends TestCase
{
    private const string START = '2026-12-30T10:00:00Z';

    private const int A_DAY_AND_A_HALF = 129_600;

    #[TestWith([0, 1])]
    #[TestWith([1, 16])]
    #[TestWith([14, 50_625])]
    public function testWaitsLongerAfterEachFailure(int $failures, int $power): void
    {
        $seconds = self::secondsBefore(self::after(new RuntimeException(), $failures));
        $milliseconds = (int) round($seconds * 1_000);

        self::assertGreaterThanOrEqual(550 * $power, $milliseconds);
        self::assertLessThanOrEqual(700 * $power, $milliseconds);
    }

    public function testLeavesAPartOfTheWaitToChance(): void
    {
        $waits = array_map(
            static fn(): float => self::secondsBefore(self::after(new RuntimeException(), failures: 9)),
            range(1, 20),
        );

        self::assertGreaterThan(1, count(array_unique($waits)));
    }

    public function testSetsAsideWhenFifteenNewAttemptsFailed(): void
    {
        self::assertFalse(self::after(new RuntimeException(), failures: 14)->isSetAside());
        self::assertTrue(self::after(new RuntimeException(), failures: 15)->isSetAside());
    }

    public function testMakesTheFifteenNewAttemptsInLessThanADayAndAHalf(): void
    {
        $total = array_sum(array_map(
            static fn(int $failures): float => self::secondsBefore(self::after(new RuntimeException(), $failures)),
            range(0, 14),
        ));

        self::assertLessThan(self::A_DAY_AND_A_HALF, $total);
        self::assertGreaterThan(86_400, $total);
    }

    #[DataProvider('failures')]
    public function testSetsAsideADayAndAHalfAfterTheFirstAttempt(Throwable $error): void
    {
        self::assertFalse(self::after($error, seconds: self::A_DAY_AND_A_HALF - 1)->isSetAside());
        self::assertTrue(self::after($error, seconds: self::A_DAY_AND_A_HALF)->isSetAside());
    }

    /** @return iterable<string, array{Throwable}> */
    public static function failures(): iterable
    {
        yield 'a failure' => [new RuntimeException()];
        yield 'a job that lasted too long' => [new JobTimedOut()];
        yield 'a service that is not called for now' => [self::pause()];
        yield 'a lock' => [LockTaken::byAnother('import')];
    }

    #[DataProvider('hopelessErrors')]
    public function testSetsAsideAtOnceWhatAnotherAttemptWouldNotChange(Throwable $error): void
    {
        self::assertTrue(self::after($error)->isSetAside());
    }

    /** @return iterable<string, array{Throwable}> */
    public static function hopelessErrors(): iterable
    {
        yield 'a refusal of the business' => [new BreadIsStale()];
        yield 'a thing that does not exist' => [NotFound::of(SellBread::class)];
        yield 'an event that cannot be read' => [new UnreadableEvent()];
        yield 'a job that stops the worker each time' => [new DeadlyJob()];
        yield 'a wrong request to a service' => [new ServiceFailed('', new HttpResponse(400))];
        yield 'an answer that is too large' => [new ServiceFailed('', new HttpResponse(200), isForGood: true)];
        yield 'a request that a service refuses' => [new ServiceFailed('', new HttpResponse(422))];
    }

    #[TestWith([404])]
    #[TestWith([500])]
    public function testTriesAgainTheOtherAnswersOfAService(int $status): void
    {
        self::assertTrue(self::isTriedAgain(new ServiceFailed('', new HttpResponse($status))));
    }

    public function testTriesAgainWhenTheAnswerIsLost(): void
    {
        self::assertTrue(self::isTriedAgain(new ServiceFailed('')));
        self::assertTrue(self::isTriedAgain(new ServiceUnavailable('')));
    }

    public function testWaitsAsLongAsTheServiceAsks(): void
    {
        $response = new HttpResponse(503, headers: ['retry-after' => '120']);

        $next = self::after(new ServiceUnavailable('', $response));

        self::assertSame([120.0, true], [self::secondsBefore($next), $next->countsAFailure]);
    }

    public function testNeverWaitsLessThanUsual(): void
    {
        $response = new HttpResponse(500, headers: ['retry-after' => '1']);

        self::assertGreaterThan(8, self::secondsBefore(self::after(new ServiceFailed('', $response), failures: 1)));
    }

    public function testNeverWaitsForMoreThanADayAndAHalfInAll(): void
    {
        $response = new HttpResponse(503, headers: ['retry-after' => '999999999']);

        $next = self::after(new ServiceUnavailable('', $response), seconds: 1_000);

        self::assertSame(128_600.0, self::secondsBefore($next));
    }

    public function testWaitsForTheEndOfThePauseOfAService(): void
    {
        $next = self::after(self::pause(), failures: 14);
        $seconds = self::secondsBefore($next);

        self::assertFalse($next->countsAFailure);
        self::assertGreaterThanOrEqual(20, $seconds);
        self::assertLessThanOrEqual(24, $seconds);
    }

    public function testComesBackSoonWhenAnotherProgramHasTheLock(): void
    {
        $next = self::after(LockTaken::byAnother('import'), failures: 15);

        self::assertSame([1.0, false], [self::secondsBefore($next), $next->countsAFailure]);
    }

    public function testGivesAnInterruptedJobBackAtOnce(): void
    {
        $next = self::after(new JobInterrupted(), failures: 14, seconds: self::A_DAY_AND_A_HALF);

        self::assertSame([0.0, false], [self::secondsBefore($next), $next->countsAFailure]);
    }

    private static function pause(): ServiceUnavailable
    {
        return new ServiceUnavailable('', retryAfter: 20, isPaused: true);
    }

    private static function isTriedAgain(Throwable $error): bool
    {
        $next = self::after($error);

        return !$next->isSetAside() && $next->countsAFailure;
    }

    private static function after(Throwable $error, int $failures = 0, int $seconds = 0): NextAttempt
    {
        $start = new DateTimeImmutable(self::START);
        $job = Job::taken(new Row([
            'id' => 'j1',
            'event' => 'BreadSold',
            'payload' => '{}',
            'trace' => '',
            'attempts' => $failures,
            'failures' => $failures,
            'unfinished_attempts' => 0,
            'first_attempt_at' => null,
            'occurred_at' => self::START,
            'called_services' => null,
        ]), $start);

        return RetryPolicy::of($job, $error, $start->modify("+{$seconds} seconds"));
    }

    private static function secondsBefore(NextAttempt $next): float
    {
        $start = new DateTimeImmutable(self::START);
        $time = $next->after($start) ?? self::fail('Nobody tries again.');

        return ((int) $time->format('Uv') - (int) $start->format('Uv')) / 1_000;
    }
}
