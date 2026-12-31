<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use LogicException;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\Schedules;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Bakery\DateBread;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\Rival\WrapBread as RivalWrapBread;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Notifications\Bakery\BreadSoldNotification;
use PHPUnit\Framework\TestCase;

final class SchedulesTest extends TestCase
{
    public function testNamesWhatTheQueueCanHold(): void
    {
        $schedules = Schedules::of([
            Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class)),
            Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
                ->each(BreadQueries::class, 'listStaleBread')),
        ], Listeners::of([], []));

        self::assertSame(
            ['CountBread schedule', 'ThrowBread schedule.each', 'ThrowBread schedule'],
            array_map(static fn(DeclaredJob $job): string => "{$job->name} {$job->event}", $schedules->jobs()),
        );
    }

    public function testRefusesTwoSchedulesOfTheSameAction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread has two schedules');

        Schedules::of([
            Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class)),
            Declared::schedule(static fn(): Schedule => Schedule::daily('15:00', CountBread::class)),
        ], Listeners::of([], []));
    }

    public function testRefusesAnActionThatHasTheNameOfAListener(): void
    {
        $listeners = Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class));
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', RivalWrapBread::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('have the same name. Rename one (F32).');

        Schedules::of([$schedule], Listeners::of($listeners, [BreadSold::class]));
    }

    /** It has no `run()`: a notification always follows an event (F1). */
    public function testRefusesANotification(): void
    {
        $file = static fn(): Schedule => Schedule::daily('03:00', BreadSoldNotification::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('BreadSoldNotification has no method run()');

        Schedules::of([Declared::schedule($file)], Listeners::of([], []));
    }

    public function testRefusesAFieldThatNoScheduleGives(): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('takes $breadId, that its schedule does not have. It has: scheduledFor (F3).');

        Schedules::of([$schedule], Listeners::of([], []));
    }

    public function testRefusesATimeThatIsNotADate(): void
    {
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', DateBread::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DateBread::run() takes $scheduledFor as a DateTimeImmutable (F3).');

        Schedules::of([$schedule], Listeners::of([], []));
    }
}
