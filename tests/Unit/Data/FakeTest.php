<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Fake;
use PHPUnit\Framework\TestCase;

final class FakeTest extends TestCase
{
    public function testTheDefaultSeedGivesTheSameValuesEveryTime(): void
    {
        $fake = new Fake();

        self::assertSame('Alan Turing', $fake->name());
        self::assertSame('ada.3939@example.com', $fake->email());
        self::assertSame('harbor', $fake->word());
        self::assertSame('Blue ocean field wind alpha cloud.', $fake->sentence());
        self::assertSame('Delta.', $fake->sentence(0));
        self::assertSame(17, $fake->number());
        self::assertSame([true, true, false, false], array_map(static fn(): bool => $fake->boolean(), range(1, 4)));
        self::assertSame(['2026-10-14', '2026-08-21'], [$fake->date(), $fake->date()]);
    }

    public function testValuesStayWithinTheirRange(): void
    {
        $fake = new Fake(7);
        $draws = range(1, 4000);
        $dates = array_map(static fn(): string => $fake->date(), $draws);
        $numbers = array_map(static fn(): int => $fake->number(), $draws);
        $picks = array_map(static fn(): string => $fake->pick(['a', 'b', 'c']), $draws);

        self::assertSame(['2026-01-01', '2026-12-31'], [min($dates), max($dates)]);
        self::assertSame([1, 100], [min($numbers), max($numbers)]);
        self::assertCount(3, array_unique($picks));
    }
}
