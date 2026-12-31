<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use LogicException;
use Orbel\Jobs\Scheduling\IntervalRecurrence;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IntervalRecurrenceTest extends TestCase
{
    #[TestWith(['10 minutes', '08:10:00', '08:20:00'])]
    #[TestWith(['1 minute', '08:19:00', '08:20:00'])]
    #[TestWith(['2 hours', '08:00:00', '10:00:00'])]
    public function testFollowsTheTimeThatPasses(string $duration, string $last, string $next): void
    {
        $recurrence = new IntervalRecurrence($duration);
        $now = new DateTimeImmutable('2026-12-30T08:19:59.999Z');

        self::assertSame($last, $recurrence->lastUntil($now)->format('H:i:s'));
        self::assertSame($next, $recurrence->nextAfter($now)->format('H:i:s'));
    }

    public function testGoesOnFromTheTimeThatHasJustCome(): void
    {
        $recurrence = new IntervalRecurrence('10 minutes');
        $now = new DateTimeImmutable('2026-12-30T08:20:00Z');

        self::assertEquals($now, $recurrence->lastUntil($now));
        self::assertEquals($now->modify('+10 minutes'), $recurrence->nextAfter($now));
    }

    #[TestWith(['59 seconds'])]
    #[TestWith(['ten minutes'])]
    public function testRefusesWhatIsNotAnInterval(string $duration): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("\"{$duration}\" is not an interval.");

        new IntervalRecurrence($duration);
    }
}
