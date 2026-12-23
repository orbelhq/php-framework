<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Codec;

use DateTimeImmutable;
use Orbel\Codec\Date;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DateTest extends TestCase
{
    public function testADayIsReadAtMidnightUtc(): void
    {
        self::assertSame('2027-02-03T00:00:00+00:00', Date::parse('2027-02-03')?->format('c'));
    }

    #[TestWith(['2027-02-30'])]
    #[TestWith(['2027-2-3'])]
    #[TestWith(['tomorrow'])]
    #[TestWith([20270203])]
    #[TestWith([null])]
    public function testAnythingElseIsNoDay(mixed $value): void
    {
        self::assertNull(Date::parse($value));
    }

    public function testAHeaderWritesAMomentInGmt(): void
    {
        $moment = new DateTimeImmutable('2027-07-01T01:30:00+02:00');

        self::assertSame('Wed, 30 Jun 2027 23:30:00 GMT', Date::http($moment));
    }
}
