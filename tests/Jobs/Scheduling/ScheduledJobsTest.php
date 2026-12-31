<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\ScheduledJobs;
use Orbel\Observability\Log;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ScheduledJobsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReplacesAJobThatWaitsForANewTry(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::queue($base, '2026-12-29');
        self::change($base, "attempts = 1, failures = 1, available_at = '2100-01-01 00:00:00.000'");

        self::assertTrue(self::queue($base, '2026-12-30'));

        self::assertSame(['2026-12-30'], self::days($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReplacesTheJobOfAWorkerThatDied(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::queue($base, '2026-12-29');
        self::change($base, 'attempts = 1, unfinished_attempts = 1');

        self::assertTrue(self::queue($base, '2026-12-30'));

        self::assertSame(['2026-12-30'], self::days($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsAJobThatWaitsForAPerson(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::queue($base, '2026-12-29');
        self::change($base, 'available_at = NULL');

        self::assertTrue(self::queue($base, '2026-12-30'));

        self::assertSame(['2026-12-29', '2026-12-30'], self::days($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNeverRunsTwiceAtTheSameTimeEvenWhenAPersonRetriesOne(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::queue($base, '2026-12-29');
        self::change($base, 'available_at = NULL');
        self::queue($base, '2026-12-30');
        self::change($base, "available_at = '2026-12-30 03:00:00.000'");
        $queue = new Workshop($base, [], static function (): void {})->queue();

        $taken = [$queue->take(self::schedule()), $queue->take(self::schedule())];

        self::assertCount(1, array_filter($taken));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotWaitForAJobThatRunsInItsTransaction(string $server): void
    {
        if ($server === 'sqlite:') {
            // Its transactions that write come one after the other, so no line is ever held by another one.
            self::assertSame('', TestDatabase::empty($server)->connection->engine->forUpdateSkipLocked());

            return;
        }

        $base = TestDatabase::withCrates($server);
        self::queue($base, '2026-12-29');
        $other = $base->again();

        $isQueued = $base->transaction->run(static function () use ($base, $other): bool {
            $base->transaction->execute('DELETE FROM background_jobs');

            return self::queue($other, '2026-12-30');
        });

        self::assertFalse($isQueued);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLetsOnlyOneProgramQueueATaskAtATime(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $other = $base->again();

        $this->expectException(DatabaseError::class);

        $base->transaction->run(static function () use ($base, $other): void {
            new ScheduledJobs($base->transaction)->replace(self::schedule(), new DateTimeImmutable());
            self::queue($other, '2026-12-30');
        });
    }

    public function testRemembersTheTraceOfWhatAskedForIt(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $trace = TraceContext::from('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');

        Log::withContext($trace->fields(), static fn(): bool => self::queue($base, '2026-12-30'));

        $jobs = $base->connection->rows(Statement::of('SELECT trace FROM background_jobs', []));
        self::assertStringContainsString(
            '4bf92f3577b34da6a3ce929d0e0e4736',
            array_first($jobs)?->text('trace') ?? '',
        );
    }

    private static function queue(TestDatabase $base, string $day): bool
    {
        return $base->transaction->run(
            static fn(): bool => new ScheduledJobs($base->transaction)
                ->replace(self::schedule(), new DateTimeImmutable($day)),
        );
    }

    private static function schedule(): Schedule
    {
        return Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class));
    }

    private static function change(TestDatabase $base, string $columns): void
    {
        $base->transaction->run(
            static fn() => $base->transaction->execute("UPDATE background_jobs SET {$columns}"),
        );
    }

    /** @return list<string> the days of the jobs that are left */
    private static function days(TestDatabase $base): array
    {
        $rows = $base->connection->rows(Statement::of('SELECT payload FROM background_jobs ORDER BY payload', []));

        return array_map(
            static fn(Row $row): string => substr($row->text('payload'), strlen('{"scheduledFor":"'), 10),
            $rows,
        );
    }
}
