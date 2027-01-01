<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Execution;

use Orbel\Jobs\Listen;
use Orbel\Lock\LockTaken;
use Orbel\Persistence\NotFound;
use Orbel\Tests\Jobs\Bakery\BreadIsStale;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\Reports;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class JobLogTest extends TestCase
{
    public function testWritesOneLineForAJob(): void
    {
        $logs = Reader::ofTheLogs();
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        $workshop->record('b1');
        $id = $workshop->firstJob()->text('id');

        $workshop->work();

        $expected = [
            'level' => 'info',
            'event.name' => 'job.done',
            'job.id' => $id,
            'job.action' => 'SellBread',
            'job.event' => 'BreadSold',
            'job.attempt' => 1,
        ];
        $lines = $logs->lines();
        $line = $lines[0] ?? [];
        self::assertCount(1, $lines);
        self::assertSame($expected, array_intersect_key($line, $expected));
        self::assertArrayHasKey('trace_id', $line);
        self::assertArrayHasKey('duration_ms', $line);
    }

    public function testWritesAFailureOnceThenWhatFollows(): void
    {
        [$exception, $end] = self::linesAfter(new RuntimeException('The oven is cold.'));

        self::assertSame(['exception', 'error'], [$exception['event.name'] ?? '', $exception['level'] ?? '']);
        self::assertSame('The oven is cold.', $exception['exception.message'] ?? '');
        self::assertSame('SellBread', $exception['job.action'] ?? '');
        self::assertSame(['job.failed', 'warn'], [$end['event.name'] ?? '', $end['level'] ?? '']);
        self::assertSame(RuntimeException::class, $end['error.type'] ?? '');
        self::assertArrayNotHasKey('exception.message', $end);
    }

    public function testGivesTheCodeOfARefusalWithoutItsSentence(): void
    {
        [$end, $nothing] = self::linesAfter(new BreadIsStale('The bread of Ada is stale.'));

        self::assertSame(['job.set_aside', 'error'], [$end['event.name'] ?? '', $end['level'] ?? '']);
        self::assertSame('bread_is_stale', $end['error.type'] ?? '');
        self::assertStringNotContainsString('Ada', serialize($end));
        self::assertSame([], $nothing);
    }

    public function testGivesTheCodeOfAThingThatDoesNotExist(): void
    {
        [$end, $nothing] = self::linesAfter(NotFound::of(SellBread::class));

        self::assertSame(['job.set_aside', 'error'], [$end['event.name'] ?? '', $end['level'] ?? '']);
        self::assertSame('sell_bread_not_found', $end['error.type'] ?? '');
        self::assertSame([], $nothing);
    }

    public function testSaysThatAJobWaitsForALock(): void
    {
        [$end, $nothing] = self::linesAfter(LockTaken::byAnother('import'));

        self::assertSame(['job.postponed', 'info'], [$end['event.name'] ?? '', $end['level'] ?? '']);
        self::assertSame([], $nothing);
    }

    public function testDoesNotSayThatAJobIsDoneWhenAnotherWorkerTookIt(): void
    {
        $logs = Reader::ofTheLogs();
        $base = TestDatabase::withCrates('sqlite:');
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->outsideTransaction(),
            static function () use ($base): void {
                $base->prepare('UPDATE background_jobs SET attempts = 2');
            },
        );
        $workshop->record('b1');

        $workshop->work();

        self::assertSame([], $logs->lines());
        self::assertCount(1, $workshop->jobs());
    }

    public function testReportsTheFirstFailureOfAJobThenTheLastOne(): void
    {
        $reports = Reports::ofTheLogs();
        $base = TestDatabase::withCrates('sqlite:');
        $workshop = Workshop::selling($base, static fn() => throw new RuntimeException('The oven is cold.'));
        $workshop->record('b1');

        $sent = [];

        while ($workshop->work()) {
            $sent[] = count($reports->messages());
            $base->prepare("UPDATE background_jobs SET available_at = '2000-01-01' WHERE available_at IS NOT NULL");
        }

        self::assertSame([1, ...array_fill(0, 14, 0), 1], $sent);
    }

    #[DataProvider('refusals')]
    public function testReportsNoRefusal(Throwable $refusal): void
    {
        $reports = Reports::ofTheLogs();
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static fn() => throw $refusal);
        $workshop->record('b1');

        $workshop->work();

        self::assertSame([], $reports->messages());
    }

    /** @return iterable<string, array{Throwable}> */
    public static function refusals(): iterable
    {
        yield 'a refusal of the business' => [new BreadIsStale('The bread is stale.')];
        yield 'a thing that does not exist' => [NotFound::of(SellBread::class)];
    }

    /** @return array{array<mixed>, array<mixed>} the two first lines */
    private static function linesAfter(Throwable $error): array
    {
        $logs = Reader::ofTheLogs();
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static fn() => throw $error);
        $workshop->record('b1');
        $workshop->work();
        $lines = $logs->lines();

        return [$lines[0] ?? [], $lines[1] ?? []];
    }
}
