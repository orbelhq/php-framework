<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use DateTimeImmutable;
use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\LocalDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalDateTest extends TestCase
{
    #[DataProvider('realDays')]
    public function testKeepsARealDay(string $value): void
    {
        self::assertSame($value, new LocalDate($value)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function realDays(): iterable
    {
        yield 'a day' => ['2027-01-05'];
        yield 'the 29th of February of a leap year' => ['2028-02-29'];
        yield 'the first one' => ['1000-01-01'];
        yield 'the last one' => ['9999-12-31'];
    }

    #[DataProvider('wrongDays')]
    public function testRefusesAWrongDay(string $value): void
    {
        $this->expectExceptionObject(new Invalid('invalid_date', 'A day is written as 2027-01-05.'));

        new LocalDate($value);
    }

    /** @return iterable<string, array{string}> */
    public static function wrongDays(): iterable
    {
        yield 'empty' => [''];
        yield 'the 29th of February of another year' => ['2027-02-29'];
        yield 'a month too many' => ['2027-13-01'];
        yield 'without zeros' => ['2027-1-5'];
        yield 'with an hour' => ['2027-01-05T10:00:00Z'];
        yield 'with a line after' => ["2027-01-05\n"];
        yield 'before the first one' => ['0999-12-31'];
    }

    #[DataProvider('places')]
    public function testSaysWhichDayItIsInAPlace(string $zone, string $day): void
    {
        $now = new DateTimeImmutable('2027-01-05T23:30:00Z');

        self::assertSame($day, LocalDate::of($now, $zone)->value);
    }

    /** @return iterable<string, array{string, string}> */
    public static function places(): iterable
    {
        yield 'same day' => ['Africa/Abidjan', '2027-01-05'];
        yield 'already tomorrow' => ['Asia/Tokyo', '2027-01-06'];
        yield 'still today' => ['America/New_York', '2027-01-05'];
    }
}
