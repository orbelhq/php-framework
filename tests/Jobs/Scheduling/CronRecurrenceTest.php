<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Jobs\Scheduling\CronRecurrence;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CronRecurrenceTest extends TestCase
{
    #[TestDox('Around $now, $fields comes at $times')]
    #[TestWith(['0 3 * * *', '2026-12-30T02:59:59.999', '2026-12-29T03:00 then 2026-12-30T03:00'])]
    #[TestWith(['0 3 * * *', '2026-12-30T03:00:00', '2026-12-30T03:00 then 2026-12-31T03:00'])]
    #[TestWith(['0 8 * * 1', '2026-12-30T12:00:00', '2026-12-28T08:00 then 2027-01-04T08:00'])]
    #[TestWith(['0 0 29 2 *', '2026-12-30T12:00:00', '2024-02-29T00:00 then 2028-02-29T00:00'])]
    public function testComesAtItsHours(string $fields, string $now, string $times): void
    {
        self::assertSame($times, self::around(new CronRecurrence($fields, new DateTimeZone('UTC')), $now));
    }

    #[TestDox('In Paris, around $now in UTC, $fields comes at $times')]
    #[TestWith(['30 2 * * *', '2026-03-28T12:00:00', '2026-03-28T01:30 then 2026-03-29T01:00'], 'skipped')]
    #[TestWith(['30 2 * * *', '2026-03-29T01:00:00', '2026-03-29T01:00 then 2026-03-30T00:30'], 'the end of the jump')]
    #[TestWith(['30 2 * * *', '2026-10-25T00:00:00', '2026-10-24T00:30 then 2026-10-25T00:30'], 'twice')]
    #[TestWith(['30 2 * * *', '2026-10-25T00:30:00', '2026-10-25T00:30 then 2026-10-26T01:30'], 'its second time')]
    #[TestWith(['*/20 * * * *', '2026-10-25T01:10:00', '2026-10-25T00:40 then 2026-10-25T02:00'], 'later')]
    public function testFollowsTheClocksThatChange(string $fields, string $now, string $times): void
    {
        $recurrence = new CronRecurrence($fields, new DateTimeZone('UTC'))->in(new DateTimeZone('Europe/Paris'));

        self::assertSame($times, self::around($recurrence, $now));
    }

    public function testKeepsItsTimeZoneInItsText(): void
    {
        self::assertSame('0 8 * * 1 Asia/Tokyo', new CronRecurrence('0 8 * * 1', new DateTimeZone('Asia/Tokyo'))->text);
    }

    #[TestWith(['0 24 * * *'], 'an hour that no clock shows')]
    #[TestWith(['0 0 30 2 *'], 'a day that no year has')]
    #[TestWith(['*/90 * * * *'], 'a step that no hour has')]
    #[TestWith(['5/15 * * * *'], 'a step without a range')]
    public function testRefusesWhatNeverComes(string $fields): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("\"{$fields}\" never comes, or has a mistake.");

        new CronRecurrence($fields, new DateTimeZone('UTC'));
    }

    private static function around(CronRecurrence $recurrence, string $now): string
    {
        $time = new DateTimeImmutable("{$now}Z");

        return $recurrence->lastUntil($time)->format('Y-m-d\TH:i')
            . ' then ' . $recurrence->nextAfter($time)->format('Y-m-d\TH:i');
    }
}
