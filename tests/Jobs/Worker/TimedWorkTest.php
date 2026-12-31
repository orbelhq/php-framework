<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\Scheduler;
use Orbel\Jobs\Worker\Cleaning;
use Orbel\Jobs\Worker\TimedWork;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class TimedWorkTest extends TestCase
{
    public function testLooksAtTheSchedulesAndAtTheTables(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::every('1 hour', CountBread::class));

        new TimedWork(
            new Scheduler($base->readSide, $base->transaction, [$schedule]),
            new Cleaning($base->readSide, $base->connection->engine, $base->transaction, []),
            new MovingClock(),
        )->runWhenDue();

        $tasks = $base->reads()->rows('SELECT name FROM scheduled_tasks ORDER BY name');
        self::assertCount(2, $tasks);
    }
}
