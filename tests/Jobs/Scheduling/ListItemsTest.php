<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use Closure;
use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Jobs\Execution\JobAction;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\ListItems;
use Orbel\Jobs\Scheduling\ScheduledJobs;
use Orbel\Jobs\Scheduling\WaitingItems;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ListItemsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAddsOneJobForEachItem(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::list($base, ['b1', '42', 'b1']);

        $rows = $base->connection->rows(
            Statement::of("SELECT payload FROM background_jobs WHERE event = 'schedule.each'", []),
        );
        $payloads = array_map(static fn(Row $job): string => $job->text('payload'), $rows);
        sort($payloads);
        self::assertSame([
            '{"breadId":"42","scheduledFor":"2026-12-30T03:00:00.000Z"}',
            '{"breadId":"b1","scheduledFor":"2026-12-30T03:00:00.000Z"}',
        ], $payloads);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoublesNoItemThatIsStillInTheQueue(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::list($base, ['waiting', 'aside']);
        self::change($base, "UPDATE background_jobs SET available_at = NULL WHERE payload LIKE '%\"aside%'");

        self::list($base, ['waiting', 'aside', 'new']);

        self::assertSame(['aside', 'new', 'waiting'], self::items($base));
    }

    #[TestWith([100_000, 0], '100,000 items')]
    #[TestWith([100_001, 1], 'one more')]
    public function testDoesTheFirstItemsAndTellsTheTeam(int $items, int $warnings): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $logs = Reader::ofTheLogs();

        self::list($base, array_map(strval(...), range(1, $items)));

        self::assertCount(100_000, self::items($base));
        self::assertSame($warnings, substr_count($logs->text(), '"event.name":"schedule.limit_reached"'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGoesOnAfterACrashWithoutTheItemsThatAreDone(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::list($base, ['b2', 'b1']);
        self::change($base, "DELETE FROM background_jobs WHERE event = 'schedule.each'");

        self::listAgain($base, static fn(): array => ['b3', 'b2', 'b1']);

        self::assertSame(['b3'], self::items($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoublesNoItemThatEndsWhileItLists(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::list($base, ['b1']);

        self::list($base, static function () use ($base): array {
            self::change($base, "DELETE FROM background_jobs WHERE event = 'schedule.each'");

            return ['b1'];
        });

        self::assertSame([], self::items($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsWhenAnotherWorkerListsTheSameItems(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Another worker lists the items of ThrowBread at the same time.');

        self::list($base, static function () use ($base): array {
            self::listAgain($base, static fn(): array => ['b1']);

            return ['b1', 'b2'];
        });
    }

    public function testKnowsMoreThanTenThousandItemsThatWait(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $items = array_map(strval(...), range(1, 10_001));
        self::list($base, $items);

        self::list($base, $items);

        self::assertCount(10_001, self::items($base));
    }

    /** @param list<string>|Closure(): list<string> $items */
    private static function list(TestDatabase $base, array|Closure $items): void
    {
        $base->transaction->run(
            static fn() => new ScheduledJobs($base->transaction)
                ->replace(self::schedule(), new DateTimeImmutable('2026-12-30T03:00:00Z')),
        );
        self::reading($base, $items instanceof Closure ? $items : static fn(): array => $items)
            ->run(Caller::system(new DateTimeImmutable()), new DateTimeImmutable('2026-12-30T03:00:00Z'));
    }

    /** @param Closure(): list<string> $read */
    private static function reading(TestDatabase $base, Closure $read): ListItems
    {
        return new ListItems(
            self::schedule(),
            'breadId',
            $read,
            new WaitingItems($base->readSide),
            $base->transaction,
        );
    }

    /** @param Closure(): list<string> $read */
    private static function listAgain(TestDatabase $base, Closure $read): void
    {
        $list = self::reading($base, $read);
        $rows = $base->connection->rows(
            Statement::of("SELECT payload FROM background_jobs WHERE event = 'schedule'", []),
        );

        JobAction::of(self::schedule()->listing(), static fn(): ListItems => $list)
            ->run(Caller::system(new DateTimeImmutable()), array_first($rows)?->text('payload') ?? '');
    }

    private static function schedule(): Schedule
    {
        return Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread'));
    }

    private static function change(TestDatabase $base, string $sql): void
    {
        $base->transaction->run(static fn() => $base->transaction->execute($sql));
    }

    /** @return list<string> the identifiers in the queue */
    private static function items(TestDatabase $base): array
    {
        $found = array_keys(new WaitingItems($base->readSide)->of('ThrowBread', 'breadId'));
        sort($found);

        return array_map(strval(...), $found);
    }
}
