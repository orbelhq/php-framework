<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\JobGroup;
use Orbel\Jobs\Queue\StoredJobs;
use Orbel\Persistence\DatabaseError;
use Orbel\Tests\Jobs\Bakery\BreadIsStale;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class StoredJobsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsTheJobsOfEachAction(string $server): void
    {
        $base = self::baseWithAJobOfEachKind($server);

        self::assertEquals([
            new JobGroup('SellBread', 'BreadSold', waiting: 1, planned: 0, setAside: 1),
            new JobGroup('WrapBread', 'BreadSold', waiting: 0, planned: 2, setAside: 0),
        ], self::stored($base)->groups());
    }

    public function testCountsAJobThatFailedAsWaiting(): void
    {
        $base = self::baseWithAJobOfEachKind('sqlite:');
        $base->prepare("UPDATE background_jobs SET available_at = '2999-01-01 00:00:00.000', attempts = 1");

        self::assertSame([2, 2], array_column(self::stored($base)->groups(), 'waiting'));
        self::assertSame([0, 0], array_column(self::stored($base)->groups(), 'planned'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsTheThingThatAJobBlocks(string $server): void
    {
        $sales = new JobGroup('SellBread', 'BreadSold', 1, 0, 1);

        $jobs = self::stored(self::baseWithAJobOfEachKind($server))->blocked($sales, 10);

        self::assertSame(['breads stale' => 'set aside'], array_column($jobs, 'state', 'aggregate'));
        self::assertSame(['{"breadId":"stale"}'], array_column($jobs, 'payload'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsAJobThatFailedButNotTheOneInProgress(string $server): void
    {
        $base = self::baseWithAJobOfEachKind($server);
        $sales = new JobGroup('SellBread', 'BreadSold', 2, 0, 0);
        $base->prepare(
            "UPDATE background_jobs SET available_at = '2999-01-01 00:00:00.000', attempts = 1, failures = 1, "
            . "unfinished_attempts = CASE WHEN aggregate = 'breads fresh' THEN 1 ELSE 0 END",
        );

        self::assertSame(
            ['breads stale' => 'failed, tried again at 2999-01-01 00:00:00 UTC'],
            array_column(self::stored($base)->blocked($sales, 10), 'state', 'aggregate'),
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsAJobWhoseWorkerStopped(string $server): void
    {
        $base = self::baseWithAJobOfEachKind($server);
        $base->prepare(
            "UPDATE background_jobs SET available_at = '2020-01-01 00:00:00.000', attempts = 1, failures = 0, "
            . 'unfinished_attempts = 1',
        );

        self::assertSame(
            array_fill_keys(['breads stale', 'breads fresh'], 'tried again at 2020-01-01 00:00:00 UTC'),
            array_column(
                self::stored($base)->blocked(new JobGroup('SellBread', 'BreadSold', 2, 0, 0), 10),
                'state',
                'aggregate',
            ),
        );
    }

    public function testSaysWhenAJobIsDue(): void
    {
        $base = self::baseWithAJobOfEachKind('sqlite:');
        $base->prepare("UPDATE background_jobs SET available_at = '2999-01-01 00:00:00.000'");
        $wrap = new JobGroup('WrapBread', 'BreadSold', 0, 2, 0);

        self::assertSame('due at 2999-01-01 00:00:00 UTC', self::stored($base)->of($wrap, 1)[0]->state ?? '');
    }

    public function testFindsAJob(): void
    {
        $jobs = self::stored(self::baseWithAJobOfEachKind('sqlite:'));
        $first = array_first($jobs->after('', 1));

        self::assertEquals($first, $jobs->find($first->id ?? ''));
        self::assertNull($jobs->find('b1'));
    }

    public function testShowsTheJobsOfOneAction(): void
    {
        $jobs = self::stored(self::baseWithAJobOfEachKind('sqlite:'));
        $wrap = new JobGroup('WrapBread', 'BreadSold', 0, 2, 0);

        self::assertCount(2, $jobs->of($wrap, 10));
        self::assertSame(['WrapBread'], array_column($jobs->of($wrap, 1), 'action'));
    }

    public function testGoesFromOneJobToTheNext(): void
    {
        $jobs = self::stored(self::baseWithAJobOfEachKind('sqlite:'));
        $first = $jobs->after('', 3);

        $next = $jobs->after(array_last($first)->id ?? '', 3);

        self::assertCount(4, array_unique(array_column([...$first, ...$next], 'id')));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testHasNoJobWithoutItsTable(string $server): void
    {
        self::assertSame([], self::stored(TestDatabase::empty($server))->groups());
    }

    public function testDoesNotHideADatabaseThatDoesNotAnswer(): void
    {
        $this->expectException(DatabaseError::class);

        self::stored(TestDatabase::unreachable())->groups();
    }

    public function testCountsAThousandJobsWithOneQuestion(): void
    {
        self::assertSame([1, 1], [self::questionsFor(10), self::questionsFor(1_000)]);
    }

    private static function questionsFor(int $jobs): int
    {
        $base = TestDatabase::withCrates('sqlite:');
        $workshop = Workshop::selling($base, static function (): void {});
        array_map(static fn(int $number) => $workshop->record("b{$number}"), range(1, $jobs));
        $source = new CountedSource($base->readSide);

        new StoredJobs($source, $base->connection->engine)->groups();

        return $source->statements;
    }

    private static function stored(TestDatabase $base): StoredJobs
    {
        return new StoredJobs($base->readSide, $base->connection->engine);
    }

    /** One sale is refused and the other waits, and both breads are wrapped tomorrow. */
    private static function baseWithAJobOfEachKind(string $server): TestDatabase
    {
        Reader::ofTheLogs();
        $base = TestDatabase::withCrates($server);
        $workshop = new Workshop($base, Declared::by(static fn(): array => [
            Listen::to('BreadSold', SellBread::class),
            Listen::to('BreadSold', WrapBread::class)->after('24 hours'),
        ]), static fn() => throw new BreadIsStale());
        $workshop->record('stale');
        $workshop->work();
        $workshop->record('fresh');

        return $base;
    }
}
