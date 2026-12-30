<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Closure;
use Orbel\Jobs\JobInterrupted;
use Orbel\Jobs\JobTimedOut;
use Orbel\Jobs\WorkerSignals;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class WorkerSignalsTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        pcntl_alarm(0);
        array_map(static fn(int $signal): bool => pcntl_signal($signal, SIG_DFL), [SIGTERM, SIGINT, SIGALRM]);
    }

    public function testMakesNoPauseAfterTheOrderToStop(): void
    {
        $signals = self::listening();
        $start = hrtime(true);

        posix_kill(posix_getpid(), SIGTERM);
        $signals->pause(2_000_000);

        self::assertLessThan(1_000_000_000, hrtime(true) - $start);
    }

    #[TestWith([SIGTERM])]
    #[TestWith([SIGINT])]
    public function testHearsTheOrderToStop(int $signal): void
    {
        $signals = self::listening();
        self::assertFalse($signals->isStopping);

        posix_kill(posix_getpid(), $signal);

        self::assertTrue($signals->isStopping);
    }

    public function testInterruptsAJobThatLastsTooLong(): void
    {
        $start = hrtime(true);

        $error = self::errorOf(static fn() => self::interruptible(self::sleepLong(...)));

        self::assertInstanceOf(JobTimedOut::class, $error);
        self::assertSame(
            'The job lasted more than 1 seconds. Give it more with ->timeout(…) (F12).',
            $error->getMessage(),
        );
        self::assertLessThan(3_000_000_000, hrtime(true) - $start);
    }

    public function testInterruptsAgainAJobThatIgnoredTheFirstTime(): void
    {
        $start = hrtime(true);

        $error = self::errorOf(static fn() => self::interruptible(static function (): void {
            self::errorOf(self::sleepLong(...));
            self::sleepLong();
        }));

        self::assertInstanceOf(JobTimedOut::class, $error);
        self::assertLessThan(5_000_000_000, hrtime(true) - $start);
    }

    public function testSaysTheInterruptionThatAJobHides(): void
    {
        $hides = static function (): void {
            self::errorOf(self::sleepLong(...));
        };
        $refuses = static fn() => throw new RuntimeException('It hides ' . self::errorOf(self::sleepLong(...))::class);

        self::assertInstanceOf(JobTimedOut::class, self::errorOf(static fn() => self::interruptible($hides)));
        self::assertInstanceOf(JobTimedOut::class, self::errorOf(static fn() => self::interruptible($refuses)));
    }

    public function testForgetsTheInterruptionOfTheJobBefore(): void
    {
        $signals = self::listening();
        $interrupted = static function (): void {
            posix_kill(posix_getpid(), SIGALRM);
        };
        self::errorOf(static fn() => $signals->within(60, static fn() => $signals->interruptible($interrupted)));
        $isDone = false;
        $work = static function () use (&$isDone): void {
            $isDone = true;
        };

        $signals->within(60, static fn() => $signals->interruptible($work));

        self::assertTrue($isDone);
    }

    public function testBeginsNothingAfterTheOrderToStop(): void
    {
        $signals = self::listening();
        posix_kill(posix_getpid(), SIGTERM);

        $error = self::errorOf(static fn() => $signals->within(60, static fn() => self::fail('It began.')));

        self::assertInstanceOf(JobInterrupted::class, $error);
    }

    public function testKeepsTheOwnErrorOfAJob(): void
    {
        $fails = static fn() => throw new RuntimeException('The oven is cold.');

        $error = self::errorOf(static fn() => self::interruptible($fails));

        self::assertSame('The oven is cold.', $error->getMessage());
    }

    public function testWaitsForThePartThatItCanInterrupt(): void
    {
        $signals = self::listening();
        $steps = [];

        $during = static function () use (&$steps): void {
            $steps[] = 'during';
        };
        $work = static function () use ($signals, $during, &$steps): void {
            posix_kill(posix_getpid(), SIGALRM);
            $steps[] = 'before';
            $signals->interruptible($during);
        };

        $error = self::errorOf(static fn() => $signals->within(60, $work));

        self::assertInstanceOf(JobTimedOut::class, $error);
        self::assertSame(['before'], $steps);
    }

    public function testLetsAJobEndThatIsBeingStored(): void
    {
        $signals = self::listening();

        $answer = $signals->within(60, static function () use ($signals): string {
            $signals->interruptible(static function (): void {});
            posix_kill(posix_getpid(), SIGALRM);

            return 'stored';
        });

        self::assertSame('stored', $answer);
    }

    public function testLeavesTheNextWorkInPeace(): void
    {
        $signals = self::listening();
        $signals->within(1, static function (): void {});

        self::assertSame(0, pcntl_alarm(0));

        posix_kill(posix_getpid(), SIGALRM);
        self::assertFalse($signals->isStopping);
    }

    public function testGivesTwentyThreeSecondsToTheJobInProgress(): void
    {
        $signals = self::listening();
        $left = 0;

        $signals->within(60, static function () use (&$left): void {
            posix_kill(posix_getpid(), SIGTERM);
            $left = pcntl_alarm(0);
        });

        self::assertSame(23, $left);
    }

    public function testKeepsTheShorterLimitOfTheJob(): void
    {
        $signals = self::listening();
        $left = 0;

        $signals->within(10, static function () use (&$left): void {
            posix_kill(posix_getpid(), SIGTERM);
            $left = pcntl_alarm(0);
        });

        self::assertSame(10, $left);
    }

    public function testNeverGivesMoreTimeWhenItIsAskedTwice(): void
    {
        $signals = self::listening();
        $left = 0;

        $signals->within(60, static function () use (&$left): void {
            posix_kill(posix_getpid(), SIGTERM);
            pcntl_alarm(5);
            posix_kill(posix_getpid(), SIGTERM);
            $left = pcntl_alarm(0);
        });

        self::assertSame(5, $left);
    }

    public function testSaysThatTheJobIsInterruptedByTheStop(): void
    {
        $signals = self::listening();

        $stopped = static function (): void {
            posix_kill(posix_getpid(), SIGTERM);
            posix_kill(posix_getpid(), SIGALRM);
        };

        $error = self::errorOf(
            static fn() => $signals->within(60, static fn() => $signals->interruptible($stopped)),
        );

        self::assertInstanceOf(JobInterrupted::class, $error);
    }

    private static function listening(): WorkerSignals
    {
        $signals = new WorkerSignals();
        $signals->listen();

        return $signals;
    }

    /** @param Closure(): void $work what a job of one second does */
    private static function interruptible(Closure $work): void
    {
        $signals = self::listening();
        $signals->within(1, static fn() => $signals->interruptible($work));
    }

    /** A signal ends a pause, so one pause is not enough. */
    private static function sleepLong(): void
    {
        $end = hrtime(true) + 20_000_000_000;

        while (hrtime(true) < $end) {
            usleep(10_000);
        }
    }

    /** @param Closure(): void $work */
    private static function errorOf(Closure $work): Throwable
    {
        try {
            $work();
        } catch (Throwable $error) {
            return $error;
        }

        self::fail('Nothing interrupts it.');
    }
}
