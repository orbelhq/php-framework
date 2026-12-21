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
        $booleans = static fn(): array => array_map(static fn(): bool => $fake->boolean(), range(1, 4));

        // In the order drawn: each value moves the seed.
        self::assertSame(
            [
                'Alan Turing', 'ada.3939@example.com', 'harbor', 'Blue ocean field wind alpha cloud.', 'Delta.', 17,
                [true, true, false, false], '2026-10-14', '2026-08-21',
            ],
            [
                $fake->name(), $fake->email(), $fake->word(), $fake->sentence(), $fake->sentence(0), $fake->number(),
                $booleans(), $fake->date(), $fake->date(),
            ],
        );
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
