<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Orbel\Clock\Duration;
use Override;
use Psr\Clock\ClockInterface;

/**
 * It only moves when the test asks.
 *
 * @internal
 */
final class TestClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new DateTimeImmutable('2030-01-07 12:00:00', new DateTimeZone('UTC'));
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $duration): void
    {
        $seconds = Duration::inSeconds($duration) ?? throw new InvalidArgumentException(
            "\"{$duration}\" is not a duration. Write it as 30 seconds, 15 minutes, 24 hours or 3 days (F23).",
        );
        $this->now = $this->now->modify("+{$seconds} seconds");
    }
}
