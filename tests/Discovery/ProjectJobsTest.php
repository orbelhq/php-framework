<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ProjectJobsTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Children::leaveTheSignals();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesATaskForEachItemWhenItsTimeComes(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite('schedules', $database, ['METRICS_WORKER_PORT' => substr(Service::closed(), 10)]);
        array_map(static fn() => $site->call('POST /v1/invoices', '{}'), range(1, 3));
        $isDue = "INSERT INTO scheduled_tasks VALUES ('RemindInvoice', '1 minute', '2026-12-30 03:00:00')";
        $database->transaction->run(static fn() => $database->transaction->execute($isDue));
        $database->readSide->close();
        $stop = Children::stopWhenEmpty($database, 'SELECT id FROM invoices WHERE reminder_count = 0 LIMIT 1');

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $counts = $database->connection->rows(Statement::of('SELECT reminder_count FROM invoices', []));
        self::assertSame([1, 1, 1], array_map(static fn(Row $row): int => $row->integer('reminder_count'), $counts));
    }
}
