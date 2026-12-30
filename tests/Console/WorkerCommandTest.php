<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use ErrorException;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\WorkerCommand;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\JobMetrics;
use Orbel\Jobs\WorkerHealth;
use Orbel\Jobs\WorkerSignals;
use Orbel\Observability\MemoryLimit;
use Orbel\Security\PrivateFolder;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WorkerCommandTest extends TestCase
{
    private string $usualMemory = '';

    #[Override]
    protected function setUp(): void
    {
        $this->usualMemory = (string) ini_get('memory_limit');
    }

    #[Override]
    protected function tearDown(): void
    {
        ini_set('memory_limit', $this->usualMemory);
        Children::leaveTheSignals();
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

    public function testDoesTheJobsNextToTheServerAndStopsIt(): void
    {
        Reader::ofTheLogs();
        $base = TestDatabase::withCrates('sqlite:');
        $workshop = Workshop::selling($base, static function (): void {});
        $workshop->record('b1');
        $base->readSide->close();
        $stop = self::stopWhenNoJobIsLeft($base);
        $file = Workshop::folder() . '/served';

        self::command($workshop, $base)->runWithServer(static function () use ($file): void {
            Children::workThenDie(static function () use ($file): void {
                file_put_contents($file, 'began');
                self::waitForTheOrder();
                file_put_contents($file, 'stopped');
            });
        });
        pcntl_waitpid($stop, $status);

        self::assertSame([], $workshop->jobs());
        self::assertSame('stopped', file_get_contents($file));
    }

    public function testLeavesItsPortToNobodyWhenTheServerRuns(): void
    {
        Reader::ofTheLogs();
        $workshop = Workshop::selling($base = TestDatabase::withCrates('sqlite:'), static function (): void {});
        $base->readSide->close();
        $file = Workshop::folder() . '/streams';
        $before = count(get_resources('stream'));

        try {
            self::command($workshop, $base)->runWithServer(static function () use ($file): void {
                file_put_contents($file, (string) count(get_resources('stream')));
                posix_kill(posix_getpid(), SIGKILL);
            });
        } catch (RuntimeException) {
            self::assertSame((string) $before, file_get_contents($file));
        }
    }

    public function testStopsTheServerWhenTheWorkerFails(): void
    {
        $workshop = Workshop::selling($base = TestDatabase::withCrates('sqlite:'), static function (): void {});
        $base->readSide->close();
        $worker = self::command($workshop, $base, '/a folder that is missing/w');
        set_error_handler(static fn(int $code, string $says) => throw new ErrorException($says));
        $start = hrtime(true);

        try {
            $worker->runWithServer(static fn() => Children::workThenDie(static fn(): int => sleep(20)));
        } catch (ErrorException $error) {
            self::assertStringContainsString('No such file or directory', $error->getMessage());
        } finally {
            restore_error_handler();
        }

        self::assertLessThan(10_000_000_000, hrtime(true) - $start);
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

    public function testStartsWhileTheDatabaseIsSilent(): void
    {
        $logs = Reader::ofTheLogs();

        self::startAndStop();

        self::assertContains('sys_startup', array_column($logs->lines(), 'event.name'));
    }

    public function testGivesHalfOfItsMemoryToAJobAtMost(): void
    {
        Reader::ofTheLogs();

        self::startAndStop(['MEMORY_LIMIT' => '2GB']);

        self::assertSame('1073741824', ini_get('memory_limit'));
    }

    public function testRefusesToStartWhenAnotherProgramHasItsPort(): void
    {
        $port = substr(Service::address(), 10);
        $site = new WitnessSite('jobs', TestDatabase::empty('sqlite:'), ['METRICS_WORKER_PORT' => $port]);

        $this->expectExceptionMessage("127.0.0.1:{$port}: Address already in use.");

        $site->command('worker');
    }

    private static function waitForTheOrder(): void
    {
        $signals = new WorkerSignals();
        $signals->listen();
        Children::waitUntil(static fn(): bool => $signals->isStopping);
    }

    private static function command(Workshop $workshop, TestDatabase $base, string $files = ''): WorkerCommand
    {
        $metrics = new JobMetrics($base->readSide, $base->connection->engine);
        $ready = static fn(): OutgoingResponse => new OutgoingResponse(204);
        $health = new WorkerHealth(Service::closed(), $ready, $metrics);

        $files = $files === '' ? Workshop::folder() . '/w' : $files;

        return new WorkerCommand($workshop->worker(), $health, $files, 1, $base->readSide, MemoryLimit::of(''));
    }

    /** @param array<string> $given more settings, by name */
    private static function startAndStop(array $given = []): void
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::unreachable()->address,
            'TRUSTED_PROXIES' => 'none',
            'METRICS_WORKER_PORT' => substr(Service::closed(), 10),
            ...$given,
        ]);
        $commands = CompositionRoot::commands($settings, new ProjectFolder(dirname(__DIR__) . '/Witness/jobs'));
        $worker = ($commands['worker'] ?? self::fail('The word is missing.'))();
        $parent = posix_getpid();
        $stop = Children::start(static function () use ($parent): void {
            usleep(1_000_000);
            posix_kill($parent, SIGTERM);
        });

        $worker->run([], static function (): void {});
        Children::waitForEnd($stop);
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
        return Children::stopWhenEmpty($database, 'SELECT id FROM background_jobs LIMIT 1');
    }
}
