<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

/** A minute passes each time that somebody looks at it, so a day is short. */
final class HastyClock implements ClockInterface
{
    private int $looks = 0;

    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-29T10:00:00Z')->modify('+' . $this->looks++ . ' minutes');
    }
}
