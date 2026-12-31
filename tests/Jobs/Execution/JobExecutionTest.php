<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Execution;

use Closure;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Jobs\Execution\JobInterrupted;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class JobExecutionTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testFindsAtTheNextTryTheServiceThatPerhapsDidTheWork(string $server): void
    {
        $found = [];
        $workshop = self::calling($server, static function (ServiceChoices $choices) use (&$found): void {
            $call = $choices->begin();
            $found[] = $choices->serviceOf($call);
            $choices->note($call, 'Alpha');

            throw new ServiceFailed('No answer.');
        });
        $workshop->work();
        $workshop->base->prepare("UPDATE background_jobs SET available_at = '2020-01-01 00:00:00.000'");

        $workshop->work();

        self::assertSame(['', 'Alpha'], $found);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheServiceBeforeItsCallEnds(string $server): void
    {
        $kept = [];
        $read = static function (ServiceChoices $choices, TestDatabase $base) use (&$kept): void {
            $choices->note($choices->begin(), 'Alpha');
            $rows = $base->connection->rows(Statement::of('SELECT called_services FROM background_jobs', []));
            $kept = array_map(static fn(Row $row): string => $row->text('called_services'), $rows);
        };

        self::calling($server, $read)->work();

        self::assertSame(['{"1":"Alpha"}'], $kept);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCallsNothingWhenAnotherWorkerTookTheJobInTheMeantime(string $server): void
    {
        $workshop = self::calling($server, static function (ServiceChoices $choices, TestDatabase $base): void {
            $base->prepare('UPDATE background_jobs SET attempts = 2');
            $choices->note($choices->begin(), 'Alpha');
        });
        $job = $workshop->take();

        $this->expectException(JobInterrupted::class);
        $this->expectExceptionMessage('Another worker took this job in the meantime.');

        $workshop->runner()->run($workshop->firstAction(), $job);
    }

    public function testKeepsNothingForAnActionInATransactionThatCallsNoService(): void
    {
        $choices = new ServiceChoices(new JobCalls(), static fn(): int => 1);
        $workshop = Workshop::selling(
            TestDatabase::withCrates('sqlite:'),
            static fn() => $choices->note($choices->begin(), 'Alpha'),
        )->choosing($choices);
        $workshop->record('b1');

        self::assertTrue($workshop->runner()->run($workshop->firstAction(), $workshop->take()));
    }

    /** @param Closure(ServiceChoices, TestDatabase): void $sale */
    private static function calling(string $server, Closure $sale): Workshop
    {
        $base = TestDatabase::withCrates($server);
        $choices = new ServiceChoices(new JobCalls(), static fn(): int => 1);
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->outsideTransaction(),
            static fn() => $sale($choices, $base),
        )->choosing($choices);
        $workshop->record('b1');

        return $workshop;
    }
}
