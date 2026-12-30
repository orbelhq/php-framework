<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class MovableClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $time)
    {
        $this->now = new DateTimeImmutable($time);
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function moveTo(string $time): void
    {
        $this->now = new DateTimeImmutable($time);
    }
}
