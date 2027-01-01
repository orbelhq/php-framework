<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use DateTimeImmutable;
use Orbel\Jobs\Worker\Cleaning;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Source;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\InterruptedSource;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class CleaningTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEmptiesTheTablesOnceAMinuteForAllThePrograms(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::addAnOldLock($base);
        self::cleaning($base)->runWhenDue();
        $afterTheFirst = self::countLocks($base);
        self::addAnOldLock($base);

        self::cleaning($base->again())->runWhenDue();

        self::assertSame([0, 1], [$afterTheFirst, self::countLocks($base)]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCleansAgainWhenTheMinuteIsOver(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::cleaning($base)->runWhenDue();
        self::endTheMinute($base);
        self::addAnOldLock($base);

        self::cleaning($base)->runWhenDue();

        self::assertSame(0, self::countLocks($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCleansAfterTheClockOfTheDatabaseWasAhead(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::cleaning($base)->runWhenDue();
        $tooFar = new DateTimeImmutable('+3 minutes')->format('Y-m-d H:i:s');
        $base->prepare("UPDATE scheduled_tasks SET next_at = '{$tooFar}'");
        self::addAnOldLock($base);

        self::cleaning($base)->runWhenDue();

        self::assertSame(0, self::countLocks($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesTheTablesToAProgramThatBeganJustBefore(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::cleaning($base)->runWhenDue();
        self::endTheMinute($base);
        $source = new InterruptedSource($base->readSide, static function () use ($base): void {
            self::cleaning($base)->runWhenDue();
            self::addAnOldLock($base);
        });

        self::cleaning($base, $source)->runWhenDue();

        self::assertSame(1, self::countLocks($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCleansTheOthersWhenATableFails(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $base->prepare('DROP TABLE cache');
        self::addAnOldLock($base);
        $logs = Reader::ofTheLogs();

        self::cleaning($base)->runWhenDue();

        self::assertSame(0, self::countLocks($base));
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    /** 2,048 old lines: `transaction_locks` has 1,024. */
    public function testCleansUntilNothingOldIsLeft(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        foreach (['a', 'b'] as $letter) {
            $lines = "SELECT CONCAT('{$letter}', slot), 'a', '2026-01-01 00:00:00' FROM transaction_locks";
            $base->prepare("INSERT INTO locks (name, owner, ends_at) {$lines}");
        }

        self::cleaning($base)->runWhenDue();

        self::assertSame(0, self::countLocks($base));
    }

    public function testStopsBeforeATableThatNeverEndsAndCleansTheOthers(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $base->prepare("INSERT INTO cache SELECT slot, '', '2026-01-01 00:00:00' FROM transaction_locks");
        $base->prepare('CREATE TRIGGER comes_back AFTER DELETE ON cache '
            . 'BEGIN INSERT INTO cache VALUES (OLD.name, OLD.content, OLD.ends_at); END');
        self::addAnOldLock($base);
        $start = hrtime(true);

        self::cleaning($base)->runAfterAnAnswer();

        self::assertLessThan(3_000_000_000, hrtime(true) - $start);
        self::assertSame(0, self::countLocks($base));
    }

    public function testLooksOnceForTheWholeServerAfterItsAnswers(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        self::cleaning($base)->runAfterAnAnswer();
        self::endTheMinute($base);
        self::addAnOldLock($base);

        self::cleaning($base)->runAfterAnAnswer();

        self::assertSame(1, self::countLocks($base));
    }

    public function testDoesNotStopAServerWhenTheDatabaseFails(): void
    {
        $base = TestDatabase::withCrates('sqlite:')->prepare('DROP TABLE scheduled_tasks');
        $logs = Reader::ofTheLogs();

        self::cleaning($base)->runAfterAnAnswer();

        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    private static function cleaning(TestDatabase $base, ?Source $source = null): Cleaning
    {
        return new Cleaning(
            $source ?? $base->readSide,
            $base->connection->engine,
            $base->transaction,
            [new OldRows('cache', 'name', 'ends_at'), new OldRows('locks', 'name', 'ends_at')],
        );
    }

    private static function addAnOldLock(TestDatabase $base): void
    {
        $base->prepare("INSERT INTO locks (name, owner, ends_at) VALUES ('old', 'a', '2026-01-01 00:00:00')");
    }

    private static function endTheMinute(TestDatabase $base): void
    {
        $base->prepare("UPDATE scheduled_tasks SET next_at = '2026-01-01 00:00:00'");
    }

    private static function countLocks(TestDatabase $base): int
    {
        return count($base->reads()->rows('SELECT name FROM locks'));
    }
}
