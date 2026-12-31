<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Jobs\Worker\ChildProcess;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SplFileObject;

final class ChildProcessTest extends TestCase
{
    public function testWorksInAnotherProcess(): void
    {
        $file = Workshop::folder() . '/child';
        $process = Children::start(static fn() => file_put_contents($file, (string) posix_getppid()));

        Children::waitForEnd($process);

        self::assertSame((string) posix_getpid(), file_get_contents($file));
    }

    public function testEndsWhenItReceivesTheSignal(): void
    {
        $process = Children::start(static fn() => sleep(20));
        $process->look();
        self::assertFalse($process->hasEnded);

        $process->signal(SIGKILL);

        Children::waitForEnd($process);
        self::assertTrue($process->hasEnded);
    }

    public function testHasEndedWhenTheSystemRefusesIt(): void
    {
        $file = Workshop::folder() . '/refused';
        $said = new SplFileObject($file, 'w');

        Children::waitForEnd(Children::start(static function () use ($said): void {
            // The system refuses nothing to its administrator.
            posix_setuid(65_534);
            posix_setrlimit(POSIX_RLIMIT_NPROC, 0, 0);
            $said->fwrite(Children::start(static fn() => sleep(20))->hasEnded ? 'ended' : 'works');
        }));

        self::assertSame('ended', file_get_contents($file));
    }

    public function testSaysThatTheSystemRefusesIt(): void
    {
        $logs = Reader::ofTheLogs();

        self::assertTrue(ChildProcess::refused()->hasEnded);
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    public function testRemembersItsEnd(): void
    {
        $process = Children::start(static fn() => null);
        Children::waitForEnd($process);

        $process->look();
        $process->signal(SIGKILL);

        self::assertTrue($process->hasEnded);
    }

    public function testSaysWhyTheWorkFailed(): void
    {
        $logs = Reader::ofTheLogs();

        $code = ChildProcess::work(static fn() => throw new RuntimeException('The oven is cold.'));

        self::assertSame(1, $code);
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    public function testEndsWithSuccess(): void
    {
        Reader::ofTheLogs();

        self::assertSame(0, ChildProcess::work(static fn() => null));
    }
}
