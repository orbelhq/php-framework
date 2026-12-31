<?php

declare(strict_types=1);

namespace Orbel\Tests\Console\Process;

use Closure;
use Orbel\Console\Process\ServerProcess;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Tests\Jobs\Children;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServerProcessTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Children::leaveTheSignals();
    }

    public function testStopsTheWorkerWhenTheServerEnds(): void
    {
        $signals = new WorkerSignals();
        $server = self::server(static fn(): null => null, $signals);

        Children::waitUntil(static function () use ($server, $signals): bool {
            $server->look();

            return $signals->isStopping;
        });

        $this->expectExceptionObject(new RuntimeException('The server stopped by itself. The lines above say why.'));
        $server->waitForEnd();
    }

    public function testStopsTheServerAsSoonAsItBegins(): void
    {
        $signals = new WorkerSignals();
        $start = hrtime(true);
        $server = self::server(static function (): void {
            for ($wait = 0; $wait < 4_000; ++$wait) {
                usleep(5_000);
            }
        }, $signals, secondsToStop: 15);

        $signals->stop();
        $server->look();
        $server->waitForEnd();

        self::assertLessThan(5_000_000_000, hrtime(true) - $start);
    }

    public function testAcceptsAServerThatHearsTheOrderFirst(): void
    {
        $this->expectNotToPerformAssertions();
        $signals = new WorkerSignals();
        $server = self::server(static fn(): null => null, $signals);

        usleep(200_000);
        $signals->stop();

        $server->waitForEnd();
    }

    public function testKillsAServerThatDoesNotStop(): void
    {
        $signals = new WorkerSignals();
        $start = hrtime(true);
        $server = self::server(static function (): void {
            pcntl_signal(SIGTERM, SIG_IGN);
            sleep(20);
        }, $signals);

        $signals->stop();
        $server->waitForEnd();

        self::assertLessThan(5_000_000_000, hrtime(true) - $start);
    }

    #[TestWith([SIGTERM])]
    #[TestWith([SIGHUP])]
    public function testLetsTheSystemStopTheServer(int $order): void
    {
        new WorkerSignals()->listen();
        pcntl_sigprocmask(SIG_BLOCK, WorkerSignals::ORDERS_TO_STOP);
        $usual = 'nothing';

        ServerProcess::become(static function () use ($order, &$usual): void {
            $usual = pcntl_signal_get_handler($order);
        });
        pcntl_sigprocmask(SIG_UNBLOCK, [SIGUSR2], $blocked);

        self::assertSame(SIG_DFL, $usual);
        self::assertSame([], $blocked);
    }

    public function testListensToTheSystemAfterTheStart(): void
    {
        $signals = new WorkerSignals();
        $server = self::server(static fn(): int => sleep(20), $signals);

        posix_kill(posix_getpid(), SIGHUP);

        self::assertTrue($signals->isStopping);
        $server->waitForEnd();
    }

    /** @param Closure(): mixed $serve */
    private static function server(Closure $serve, WorkerSignals $signals, int $secondsToStop = 1): ServerProcess
    {
        return ServerProcess::start(static fn() => Children::workThenDie($serve), $signals, $secondsToStop);
    }
}
