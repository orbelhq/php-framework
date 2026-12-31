<?php

declare(strict_types=1);

namespace Orbel\Tests\Clock;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class MovingClock implements ClockInterface
{
    private DateTimeImmutable $now;

    private int $millisecondsOfTheStop = 0;

    /** @var ?int the nanosecond when it began to run, null while only the test moves it */
    private ?int $runsSince = null;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-29T10:00:00Z');
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        [$stop, $this->millisecondsOfTheStop] = [$this->millisecondsOfTheStop, 0];
        $this->stop($stop);
        $answer = $this->now->modify("+{$this->microsecondsOfTheRun()} microseconds");
        $this->stop($stop);

        return $answer;
    }

    /** From now on, it also moves with the real time, as the clock of the database does. */
    public function run(): void
    {
        $this->runsSince = hrtime(true);
    }

    /** The system stops the program for this time, just before it reads the clock and just after. */
    public function stopAroundNextRead(int $milliseconds): void
    {
        $this->millisecondsOfTheStop = $milliseconds;
    }

    public function advance(string $duration): void
    {
        $this->now = $this->now->modify("+{$duration}");
    }

    private function stop(int $milliseconds): void
    {
        usleep($milliseconds * 1_000);

        if ($this->runsSince === null) {
            $this->advance("{$milliseconds} milliseconds");
        }
    }

    private function microsecondsOfTheRun(): int
    {
        return $this->runsSince === null ? 0 : intdiv(hrtime(true) - $this->runsSince, 1_000);
    }
}
