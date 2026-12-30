<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\Persistence\Statement;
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
        $site = new WitnessSite('jobs', $database);
        $order = self::placeOrder($site, 'first', 'second');
        $stop = self::stopWhenNoJobIsLeft($database);

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $page = $site->call("GET /v1/printed-pages/{$order}")->response->content;
        self::assertSame('{"texts":"first,second","callerId":"system"}', $page);
        self::assertSame('{"total":2}', $site->call("GET /v1/note-counts/{$order}")->response->content);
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
