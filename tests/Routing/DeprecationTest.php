<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use LogicException;
use Orbel\Routing\Deprecation;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DeprecationTest extends TestCase
{
    private const string GUIDE = 'https://example.com/guide';

    public function testBeginsAndEndsWithTheDayInUtc(): void
    {
        $end = Deprecation::of('2026-01-15', '2026-06-30', self::GUIDE);

        self::assertSame(
            ['2026-01-15T00:00:00+00:00', '2026-06-30T00:00:00+00:00'],
            [$end->since->format(DATE_ATOM), $end->until->format(DATE_ATOM)],
        );
    }

    public function testCanEndOnTheDayWhenItIsSaid(): void
    {
        $end = Deprecation::of('2026-01-15', '2026-01-15', self::GUIDE);

        self::assertEquals($end->since, $end->until);
    }

    #[TestWith(['15/01/2026'], 'another form')]
    #[TestWith(['2026-02-30'], 'a day that does not exist')]
    public function testRefusesWhatIsNotADay(string $day): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("'{$day}' is not a day");

        Deprecation::of('2026-01-15', $day, self::GUIDE);
    }

    public function testRefusesAnEndBeforeItIsSaid(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the address would end on 2026-01-14, before 2026-01-15');

        Deprecation::of('2026-01-15', '2026-01-14', self::GUIDE);
    }

    #[TestWith(['/guide'], 'a part of an address')]
    #[TestWith(['mailto:ann@example.com'], 'not a page')]
    public function testRefusesAGuideThatNobodyCanOpen(string $guide): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("->deprecated(guide: '{$guide}'): write a whole address");

        Deprecation::of('2026-01-15', '2026-06-30', $guide);
    }

    public function testKeepsTheGuideInsideItsLink(): void
    {
        $end = Deprecation::of('2026-01-15', '2026-06-30', 'https://example.com/a>; rel="next"');

        self::assertStringNotContainsString('>', $end->guide);
    }
}
