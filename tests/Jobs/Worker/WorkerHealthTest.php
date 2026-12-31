<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\WorkerGroup;
use Orbel\Jobs\Worker\WorkerHealth;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Jobs\JobsPage;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SplQueue;

final class WorkerHealthTest extends TestCase
{
    #[TestWith(['/health/live', 503])]
    #[TestWith(['/health/ready', 204])]
    #[TestWith(['/metrics', 200])]
    #[TestWith(['/v1/orders', 404])]
    public function testAnswersAtItsAddresses(string $path, int $status): void
    {
        self::assertSame($status, self::ask($path)->status);
    }

    public function testShowsTheNumbersInTheFormatOfPrometheus(): void
    {
        $answer = self::ask('/metrics');

        self::assertSame(['Content-Type' => 'text/plain; version=0.0.4; charset=utf-8'], $answer->headers);
        self::assertStringContainsString("events_pending 0\n", $answer->content);
    }

    public function testLeavesOutTheNumbersOfTheJobsWithoutTheDatabase(): void
    {
        $logs = Reader::ofTheLogs();

        $answer = self::ask('/metrics', TestDatabase::unreachable());

        self::assertSame(200, $answer->status);
        self::assertStringNotContainsString('events_', $answer->content);
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    public function testGivesTheProcessesOfTheWorkerToItsNumbers(): void
    {
        $asked = new SplQueue();
        $page = JobsPage::of(TestDatabase::withCrates('sqlite:'));
        $health = new WorkerHealth('', static fn(): OutgoingResponse => new OutgoingResponse(204), static function (
            array $processes,
        ) use ($asked, $page): MetricsPage {
            $asked->enqueue($processes);

            return $page;
        });

        $health->answer('/metrics', new WorkerGroup('', 1, new WorkerSignals(), static function (): void {}));

        self::assertSame([[posix_getpid()]], iterator_to_array($asked));
    }

    /** No place of this worker is open. */
    private static function ask(string $path, ?TestDatabase $database = null): OutgoingResponse
    {
        $base = $database ?? TestDatabase::withCrates('sqlite:');
        $group = new WorkerGroup('', 1, new WorkerSignals(), static function (): void {});

        $ready = static fn(): OutgoingResponse => new OutgoingResponse(204);

        return new WorkerHealth('', $ready, static fn(): MetricsPage => JobsPage::of($base))->answer($path, $group);
    }
}
