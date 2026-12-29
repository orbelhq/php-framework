<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final class MovingClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2026-12-29T10:00:00Z');
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $duration): void
    {
        $this->now = $this->now->modify("+{$duration}");
    }
}
