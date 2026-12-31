<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\Quota;
use Orbel\Security\Limits\SqlCounter;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class SqlCounterTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsForAllTheServersTogether(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $clock = new MovingClock();

        self::ask($database, $clock);
        self::ask($database->again(), $clock);
        $last = self::ask($database, $clock);
        $refused = self::ask($database->again(), $clock);

        self::assertSame([0, false], [$last->remaining(), $last->isExceeded()]);
        self::assertSame([0, true], [$refused->remaining(), $refused->isExceeded()]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStartsAgainAtTheEndThatTheFirstRequestGave(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $clock = new MovingClock();
        self::ask($database, $clock);

        $clock->advance('59 minutes 59 seconds 1 millisecond');
        $before = self::ask($database, $clock);
        $clock->advance('999 milliseconds');
        $after = self::ask($database, $clock);

        self::assertSame([1, 1], [$before->remaining(), $before->secondsLeft]);
        self::assertSame([2, 3_600], [$after->remaining(), $after->secondsLeft]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysWhatOneMoreRequestWouldReceiveWithoutCountingIt(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $clock = new MovingClock();
        $before = self::look($database, $clock);
        self::ask($database, $clock);
        self::ask($database, $clock);
        $clock->advance('1 minute');

        $lastOne = self::look($database, $clock);
        self::ask($database, $clock);
        $refused = self::look($database, $clock);
        $clock->advance('59 minutes');

        self::assertSame([1, 3_600], [$before->requests, $before->secondsLeft]);
        self::assertSame([3, 3_540, false], [$lastOne->requests, $lastOne->secondsLeft, $lastOne->isExceeded()]);
        self::assertTrue($refused->isExceeded());
        self::assertSame(1, self::look($database, $clock)->requests);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsEveryoneWhoAsksAtOnce(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $clock = new MovingClock();
        $programs = array_map(static fn(): int => self::askInAnotherProgram($database, $clock), range(1, 8));

        array_map(static fn(int $program): int => pcntl_waitpid($program, $status), $programs);

        $rows = $database->readSide->rows(Statement::of('SELECT total FROM rate_limits', []));
        self::assertSame([8], array_map(static fn(Row $row): int => $row->integer('total'), $rows));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesACountAwayADayAfterItsEnd(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $database->prepare("INSERT INTO rate_limits VALUES ('old', 1, '{$database->hoursAgo(25)}')");
        $database->prepare("INSERT INTO rate_limits VALUES ('ada', 1, '{$database->hoursAgo(23)}')");

        SqlCounter::oldRows()->removeBatch($database->transaction);

        $rows = $database->readSide->rows(Statement::of('SELECT name FROM rate_limits', []));
        self::assertSame(['ada'], array_map(static fn(Row $row): string => $row->text('name'), $rows));
    }

    private static function look(TestDatabase $database, MovingClock $clock): Quota
    {
        return new SqlCounter($database->transaction)->look(Limit::read('3 per hour', ['ip']), 'ada', $clock->now());
    }

    private static function ask(TestDatabase $database, MovingClock $clock): Quota
    {
        return new SqlCounter($database->transaction)->count(Limit::read('3 per hour', ['ip']), 'ada', $clock->now());
    }

    private static function askInAnotherProgram(TestDatabase $database, MovingClock $clock): int
    {
        $child = pcntl_fork();

        if ($child === 0) {
            try {
                self::ask($database->again(), $clock);
            } finally {
                posix_kill(posix_getpid(), SIGKILL);
            }
        }

        return $child;
    }
}
