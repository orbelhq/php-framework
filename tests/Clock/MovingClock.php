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

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-29T10:00:00Z');
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        [$stop, $this->millisecondsOfTheStop] = [$this->millisecondsOfTheStop, 0];
        $this->stop($stop);
        $answer = $this->now;
        $this->stop($stop);

        return $answer;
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
        $this->advance("{$milliseconds} milliseconds");
    }
}
