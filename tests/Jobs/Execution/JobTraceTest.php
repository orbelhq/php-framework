<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Execution;

use Orbel\Jobs\Listen;
use Orbel\Jobs\Worker\Worker;
use Orbel\Observability\Log;
use Orbel\Observability\Tracing\TraceContext;
use Orbel\Persistence\DatabaseError;
use Orbel\Tests\Jobs\Bakery\BreadIsStale;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Observability\Traces;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class JobTraceTest extends TestCase
{
    public function testGoesOnWithTheTraceOfTheRequestThatCausedTheJob(): void
    {
        Reader::ofTheLogs();
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        $request = TraceContext::from('');
        Log::withContext($request->fields(), static fn() => $workshop->record('b1'));
        $traces = Traces::ofNothingYet();

        $workshop->worker(tracer: $traces->tracer)->workOnce(Workshop::heartbeat());

        $job = $traces->sent()->span('SellBread');
        self::assertSame([5, $request->span], [$job->kind, $job->parent]);
        self::assertSame('BreadSold', $job->attributes['job.event'] ?? '');
        self::assertFalse($job->hasFailed);
    }

    public function testShowsAJobWhoseDatabaseFails(): void
    {
        Reader::ofTheLogs();
        $base = TestDatabase::withCrates('sqlite:');
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->outsideTransaction(),
            static function () use ($base): void {
                $base->prepare('DROP TABLE background_jobs');
            },
        );
        $workshop->record('b1');
        $traces = Traces::ofNothingYet();

        $error = self::errorOf($workshop->worker(tracer: $traces->tracer));

        self::assertSame($error::class, $traces->sent()->span('SellBread')->attributes['error.type'] ?? '');
    }

    private static function errorOf(Worker $worker): DatabaseError
    {
        try {
            $worker->workOnce(Workshop::heartbeat());
        } catch (DatabaseError $error) {
            return $error;
        }

        self::fail('The database did not fail.');
    }

    public function testShowsAJobThatFailed(): void
    {
        Reader::ofTheLogs();
        $workshop = Workshop::selling(
            TestDatabase::withCrates('sqlite:'),
            static fn() => throw new BreadIsStale('The bread of Ada is stale.'),
        );
        $workshop->record('b1');
        $traces = Traces::ofNothingYet();

        $workshop->worker(tracer: $traces->tracer)->workOnce(Workshop::heartbeat());

        $job = $traces->sent()->span('SellBread');
        self::assertSame([true, 'bread_is_stale'], [$job->hasFailed, $job->attributes['error.type'] ?? '']);
    }
}
