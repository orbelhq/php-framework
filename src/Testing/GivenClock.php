<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface;

/**
 * The clock that a test wrote, read in UTC as the core does.
 *
 * @internal
 */
final readonly class GivenClock implements ClockInterface
{
    public function __construct(private ClockInterface $clock) {}

    #[Override]
    public function now(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
    }
}
