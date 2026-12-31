<?php

declare(strict_types=1);

namespace Orbel\Jobs\Scheduling;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * What a clock on the wall shows in one place. An hour that it shows is written as if it were in UTC, where each day
 * has 24 hours.
 *
 * @internal
 */
final readonly class WallClock
{
    private const int SECONDS_IN_A_DAY = 86_400;

    public function __construct(private DateTimeZone $zone) {}

    /** @return DateTimeImmutable the latest hour that it showed until now: in autumn, the clock goes back */
    public function latest(DateTimeImmutable $now): DateTimeImmutable
    {
        $end = $now->getTimestamp();
        $latest = PHP_INT_MIN;

        foreach ($this->offsets($end - self::SECONDS_IN_A_DAY, $end) as $start => $offset) {
            $latest = max($latest, $end + $offset);
            $end = $start - 1;
        }

        return new DateTimeImmutable("@{$latest}");
    }

    /** An hour that comes twice counts the first time, and one that does not exist is the end of the jump (F16). */
    public function instantOf(DateTimeInterface $shown): DateTimeImmutable
    {
        $hour = $shown->getTimestamp();
        $first = $hour;
        $end = PHP_INT_MAX;

        foreach ($this->offsets($hour - self::SECONDS_IN_A_DAY, $hour + self::SECONDS_IN_A_DAY) as $start => $offset) {
            $instant = max($start, $hour - $offset);
            $first = $instant < $end ? $instant : $first;
            $end = $start;
        }

        return new DateTimeImmutable("@{$first}");
    }

    /** @return array<int, int> the seconds of advance on UTC, by the time when each one begins, the last one first */
    private function offsets(int $from, int $to): array
    {
        // PHP leaves out some of the ones that are exactly at the end.
        $transitions = $this->zone->getTransitions($from, $to + 1);
        $offsets = array_column($transitions === false ? [] : $transitions, 'offset', 'ts');

        unset($offsets[$to + 1]);

        return array_reverse($offsets, true);
    }
}
