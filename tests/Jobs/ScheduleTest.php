<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Jobs\Schedule;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase
{
    public function testRunsAnActionAtTheSameHourEachDay(): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:05', CountBread::class));

        $next = $schedule->recurrence->nextAfter(new DateTimeImmutable('2026-12-30T12:00:00Z'));
        self::assertSame('2026-12-31T03:05:00+00:00', $next->format('c'));
        self::assertSame(['CountBread', 'Bakery'], [$schedule->name, $schedule->domain]);
    }

    public function testRunsAnActionAtTheHourOfOnePlace(): void
    {
        $schedule = Declared::schedule(
            static fn(): Schedule => Schedule::cron('0 8 * * 1', CountBread::class)->timeZone('Europe/Paris'),
        );

        $next = $schedule->recurrence->nextAfter(new DateTimeImmutable('2026-12-30T12:00:00Z'));
        self::assertSame('2027-01-04T07:00:00+00:00', $next->format('c'));
    }

    public function testRunsAnActionAgainAndAgain(): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::every('10 minutes', CountBread::class));

        self::assertSame('10 minutes', $schedule->recurrence->text);
    }

    public function testAsksForTheActionInAnotherWayForEachItem(): void
    {
        $declare = static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread');
        $schedule = Declared::schedule($declare);

        self::assertSame(['schedule.each', 'schedule'], [$schedule->event, $schedule->listing()->event]);
        self::assertSame([null, 1], [$schedule->mostAtOnce, $schedule->listing()->mostAtOnce]);
        self::assertSame('ThrowBread', $schedule->listing()->name);
        self::assertSame('breadId', $schedule->items?->field);
    }

    public function testLimitsTheItemsThatRunAtTheSameTime(): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread')
            ->concurrency(5));

        self::assertSame([5, 1], [$schedule->mostAtOnce, $schedule->listing()->mostAtOnce]);
    }

    public function testRefusesAConcurrencyWithoutItems(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread: a task never runs twice at the same time (F14).');

        Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class)->concurrency(5));
    }

    public function testRefusesATimeZoneForAnInterval(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread: every() follows the time that passes');

        Declared::schedule(static fn(): Schedule => Schedule::every('24 hours', CountBread::class)->timeZone('UTC'));
    }

    #[TestWith(['10 minutes', 600], 'more than the usual time')]
    #[TestWith(['5 seconds', 60], 'less')]
    public function testGivesALongerTimeToTheListingToo(string $timeout, int $seconds): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread')
            ->timeout($timeout));

        self::assertSame($seconds, $schedule->listing()->timeoutSeconds);
    }

    /** @param Closure(): Schedule $declare */
    #[DataProvider('mistakes')]
    public function testNamesTheActionWhoseTimesHaveAMistake(Closure $declare): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread: "');

        Declared::schedule($declare);
    }

    /** @return iterable<string, array{Closure(): Schedule}> */
    public static function mistakes(): iterable
    {
        yield 'every' => [static fn(): Schedule => Schedule::every('ten minutes', CountBread::class)];
        yield 'cron' => [static fn(): Schedule => Schedule::cron('0 24 * * *', CountBread::class)];
    }

    #[TestWith(['24:00'])]
    #[TestWith(['3:00'])]
    #[TestWith(['03:60'])]
    #[TestWith(["03:00\n"])]
    public function testRefusesWhatIsNotAnHour(string $hour): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("is not an hour. Write it as '03:00' (F3).");

        Declared::schedule(static fn(): Schedule => Schedule::daily($hour, CountBread::class));
    }

    #[TestWith(['Europe/Pariss'])]
    #[TestWith(['+01:00'])]
    public function testRefusesWhatIsNotATimeZone(string $zone): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("\"{$zone}\" is not a time zone.");

        Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class)->timeZone($zone));
    }
}
