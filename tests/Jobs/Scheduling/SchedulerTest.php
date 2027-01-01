<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\Scheduler;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\InterruptedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SchedulerTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBeginsANewTaskAtItsNextTime(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::look($base, '1 hour');

        $task = self::task($base);
        self::assertSame(['CountBread', '1 hour'], [$task->text('name'), $task->text('recurrence')]);
        self::assertGreaterThan(new DateTimeImmutable(), $task->time('next_at'));
        self::assertSame([], self::jobs($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCatchesUpTheLastTimeThatCameOnceForAllTheWorkers(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        self::missADay($base);

        self::look($base, '1 hour');
        self::look($base->again(), '1 hour');

        $hour = new DateTimeImmutable('@' . intdiv(time(), 3_600) * 3_600)->format('Y-m-d\TH:i:s');
        $payloads = array_map(static fn(Row $job): string => $job->text('payload'), self::jobs($base));
        self::assertSame(["{\"scheduledFor\":\"{$hour}.000Z\"}"], $payloads);
    }

    /**
     * @param string $change what another worker does between the look and the lock
     * @param list<string> $left the next times
     */
    #[DataProvider('changes')]
    public function testLeavesATimeThatAnotherWorkerTook(string $server, string $change, array $left): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        self::missADay($base);
        $source = new InterruptedSource($base->readSide, static fn() => self::change($base, $change));

        new Scheduler($source, $base->transaction, [self::schedule('1 hour')])->queueDue(new DateTimeImmutable());

        self::assertSame([], self::jobs($base));
        $times = $base->connection->rows(Statement::of('SELECT next_at FROM scheduled_tasks', []));
        $next = array_map(static fn(Row $task): string => $task->time('next_at')->format('Y-m-d H:i:s'), $times);
        self::assertSame($left, $next);
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function changes(): iterable
    {
        $soon = new DateTimeImmutable('+30 minutes')->format('Y-m-d H:i:s');
        $done = "UPDATE scheduled_tasks SET next_at = '{$soon}.000'";

        foreach (TestDatabase::servers() as $name => [$server]) {
            yield "{$name}, already done" => [$server, $done, [$soon]];
            yield "{$name}, no line to lock" => [$server, 'DELETE FROM scheduled_tasks', []];
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsAgainFromNowWhenItsTimesChange(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');

        self::look($base, '2 hours');

        $task = self::task($base);
        self::assertSame('2 hours', $task->text('recurrence'));
        self::assertGreaterThan(new DateTimeImmutable(), $task->time('next_at'));
        self::assertSame([], self::jobs($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheTimeThatCameBeforeItsTimesChange(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        self::missADay($base);
        $missed = self::task($base)->time('next_at')->format('Y-m-d\TH:i:s.v');

        self::look($base, '2 hours');

        $payloads = array_map(static fn(Row $job): string => $job->text('payload'), self::jobs($base));
        self::assertSame(["{\"scheduledFor\":\"{$missed}Z\"}"], $payloads);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesTheTimesOfTheVersionThatStartedLast(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $former = self::scheduler($base, '1 hour');
        $former->queueDue(new DateTimeImmutable());
        $former->queueDue(new DateTimeImmutable());
        self::look($base, '2 hours');
        self::missADay($base);

        $former->queueDue(new DateTimeImmutable('+1 hour'));

        self::assertSame('2 hours', self::task($base)->text('recurrence'));
        self::assertSame([], self::jobs($base));
    }

    public function testLeavesTheTimesOfAVersionThatStartedAtTheSameMoment(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::look($base, '3 hours');
        $first = self::scheduler($base, '1 hour');
        $first->queueDue(new DateTimeImmutable());
        self::look($base, '2 hours');

        $first->queueDue(new DateTimeImmutable());

        self::assertSame('2 hours', self::task($base)->text('recurrence'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSkipsTheTimeOfATaskThatStillRunsAndSaysIt(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        self::missADay($base);
        self::look($base, '1 hour');
        new Workshop($base, [], static function (): void {})->queue()->take(self::schedule('1 hour'));
        $running = self::jobs($base);
        self::missADay($base);
        $logs = Reader::ofTheLogs();

        self::look($base, '1 hour');

        self::assertEquals($running, self::jobs($base));
        $lines = $logs->lines();
        self::assertSame(['schedule.skipped'], array_column($lines, 'event.name'));
        self::assertSame(['CountBread'], array_column($lines, 'job.action'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testComesBackAfterTheClockOfTheDatabaseWasAhead(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        self::change($base, 'UPDATE scheduled_tasks SET next_at = ?', new DateTimeImmutable('+1 year'));

        self::look($base, '1 hour');

        self::assertLessThanOrEqual(new DateTimeImmutable('+1 hour'), self::task($base)->time('next_at'));
        self::assertSame([], self::jobs($base));
    }

    public function testDoesNotRunTwiceWhenTheClockGoesBackALittle(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::look($base, '1 hour');
        $next = self::task($base)->time('next_at')->modify('+1 hour');
        self::change($base, 'UPDATE scheduled_tasks SET next_at = ?', $next);

        self::look($base, '1 hour');

        self::assertEquals($next, self::task($base)->time('next_at'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksOneQuestionWhenNothingIsDue(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::look($base, '1 hour');
        $source = new CountedSource($base->readSide);

        new Scheduler($source, $base->transaction, [self::schedule('1 hour')])->queueDue(new DateTimeImmutable());
        new Scheduler($source, $base->transaction, [])->queueDue(new DateTimeImmutable());

        self::assertSame(1, $source->statements);
    }

    private static function look(TestDatabase $base, string $interval): void
    {
        self::scheduler($base, $interval)->queueDue(new DateTimeImmutable());
    }

    private static function scheduler(TestDatabase $base, string $interval): Scheduler
    {
        return new Scheduler($base->readSide, $base->transaction, [self::schedule($interval)]);
    }

    private static function schedule(string $interval): Schedule
    {
        return Declared::schedule(static fn(): Schedule => Schedule::every($interval, CountBread::class));
    }

    private static function missADay(TestDatabase $base): void
    {
        self::change($base, 'UPDATE scheduled_tasks SET next_at = ?', new DateTimeImmutable('-1 day'));
    }

    private static function change(TestDatabase $base, string $sql, mixed ...$values): void
    {
        $base->transaction->run(static fn() => $base->transaction->execute($sql, ...$values));
    }

    private static function task(TestDatabase $base): Row
    {
        $rows = $base->connection->rows(Statement::of('SELECT * FROM scheduled_tasks', []));

        return array_first($rows) ?? throw new RuntimeException('No task has a time.');
    }

    /** @return list<Row> */
    private static function jobs(TestDatabase $base): array
    {
        return $base->connection->rows(Statement::of('SELECT * FROM background_jobs ORDER BY id', []));
    }
}
