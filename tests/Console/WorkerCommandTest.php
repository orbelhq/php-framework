<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\Console\WorkerCommand;
use Orbel\Http\Message\Response;
use Orbel\Jobs\JobMetrics;
use Orbel\Jobs\WorkerHealth;
use Orbel\Persistence\Statement;
use Orbel\Security\PrivateFolder;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class WorkerCommandTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        array_map(static fn(int $signal): bool => pcntl_signal($signal, SIG_DFL), [SIGTERM, SIGINT, SIGALRM]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesWhatTheRequestsLeft(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite('jobs', $database, ['METRICS_WORKER_PORT' => substr(Service::closed(), 10)]);
        $order = self::placeOrder($site, 'first', 'second');
        $stop = self::stopWhenNoJobIsLeft($database);

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $page = $site->call("GET /v1/printed-pages/{$order}")->response->content;
        self::assertSame('{"texts":"first,second","callerId":"system"}', $page);
        self::assertSame('{"total":2}', $site->call("GET /v1/note-counts/{$order}")->response->content);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNeverSharesTheConnectionOfTheStart(string $server): void
    {
        Reader::ofTheLogs();
        $base = TestDatabase::withCrates($server);
        $markTheConnection = static function () use ($base): void {
            $base->transaction->execute('CREATE TEMPORARY TABLE marks (id INTEGER)');
        };
        $workshop = Workshop::selling($base, $markTheConnection);
        $workshop->record('b1');
        $base->readSide->close();
        $stop = self::stopWhenNoJobIsLeft($base);
        $base->transaction->run($markTheConnection);

        self::command($workshop, $base)->run([], static function (): void {});
        pcntl_waitpid($stop, $status);

        self::assertSame([], $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensOnePlaceForADatabaseWithOneWriter(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $address = Service::closed();
        $site = new WitnessSite('jobs', $database, ['METRICS_WORKER_PORT' => substr($address, 10)]);
        self::placeOrder($site, 'first');
        $stop = self::stopWhenNoJobIsLeft($database);

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $files = PrivateFolder::in(sys_get_temp_dir()) . '/worker-' . hash('xxh128', $address) . '-place-*';
        self::assertCount(str_starts_with($server, 'sqlite') ? 1 : 4, (array) glob($files));
    }

    public function testRefusesToStartWhenAnotherProgramHasItsPort(): void
    {
        $port = substr(Service::address(), 10);
        $site = new WitnessSite('jobs', TestDatabase::empty('sqlite:'), ['METRICS_WORKER_PORT' => $port]);

        $this->expectExceptionMessage("127.0.0.1:{$port}: Address already in use.");

        $site->command('worker');
    }

    private static function command(Workshop $workshop, TestDatabase $base): WorkerCommand
    {
        $metrics = new JobMetrics($base->readSide, $base->connection->engine);
        $health = new WorkerHealth(Service::closed(), static fn(): Response => new Response(204), $metrics);

        return new WorkerCommand($workshop->worker(), $health, Workshop::folder() . '/w', 1, $base->readSide);
    }

    private static function placeOrder(WitnessSite $site, string ...$notes): string
    {
        $placed = json_decode($site->call('POST /v1/orders', '{}')->response->content);
        $order = is_object($placed) && isset($placed->id) && is_string($placed->id) ? $placed->id : '';

        foreach ($notes as $note) {
            $site->call("POST /v1/orders/{$order}/notes", "{\"text\":\"{$note}\"}");
        }

        return $order;
    }

    /** @return int the process that waits for it */
    private static function stopWhenNoJobIsLeft(TestDatabase $database): int
    {
        $process = pcntl_fork();

        if ($process === 0) {
            $jobs = Statement::of('SELECT id FROM background_jobs LIMIT 1', []);
            $own = $database->again()->connection;

            for ($look = 0; $look < 1_000 && $own->rows($jobs) !== []; ++$look) {
                usleep(10_000);
            }

            posix_kill(posix_getppid(), SIGTERM);
            posix_kill(posix_getpid(), SIGKILL);
        }

        return $process;
    }
}
