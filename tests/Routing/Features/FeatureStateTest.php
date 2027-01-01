<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Routing\Features\FeatureState;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeatureStateTest extends TestCase
{
    private const int VISITORS = 1_000;

    #[TestDox('$state reaches about $share visitors of 1,000')]
    #[TestWith(['on', 1_000])]
    #[TestWith(['99%', 990])]
    #[TestWith(['50%', 500])]
    #[TestWith(['1%', 10])]
    #[TestWith(['off', 0])]
    public function testReachesAShareOfTheVisitors(string $state, int $share): void
    {
        self::assertEqualsWithDelta($share, count(self::reached('refund', $state)), 60);
    }

    public function testKeepsTheFirstVisitorsWhenTheShareGrows(): void
    {
        self::assertSame([], array_diff(self::reached('refund', '10%'), self::reached('refund', '20%')));
    }

    public function testCountsAPersonWhateverTheirAddress(): void
    {
        $half = FeatureState::read('50%', Guards::of());
        $isOpen = static fn(int $address): ?bool
            => $half?->isOpenFor('refund', new Caller(new DateTimeImmutable(), 'ann', "address {$address}"));

        self::assertCount(1, array_unique(array_map($isOpen, range(1, 20)), SORT_REGULAR));
    }

    #[TestWith(['ann', true])]
    #[TestWith(['bob', false])]
    public function testReachesThoseThatAGuardAllows(string $person, bool $isOpen): void
    {
        $caller = new Caller(new DateTimeImmutable(), $person);

        $state = FeatureState::read('AnnOnly', Guards::of(AnnOnly::class));

        self::assertSame($isOpen, $state?->isOpenFor('refund', $caller));
    }

    public function testDoesNotGiveEachFeatureToTheSameVisitors(): void
    {
        self::assertNotSame(self::reached('refund', '10%'), self::reached('quote', '10%'));
    }

    #[TestDox('Does not read "$state"')]
    #[TestWith([''])]
    #[TestWith(['maybe'])]
    #[TestWith(['ON'])]
    #[TestWith(['0%'])]
    #[TestWith(['100%'])]
    #[TestWith(['10'])]
    #[TestWith(["10%\n"])]
    public function testReadsNothingElse(string $state): void
    {
        self::assertNull(FeatureState::read($state, Guards::of(AnnOnly::class)));
    }

    private static function visitor(int $number): Caller
    {
        return new Caller(new DateTimeImmutable(), address: "visitor {$number}");
    }

    /** @return list<int> */
    private static function reached(string $feature, string $state): array
    {
        $opened = FeatureState::read($state, Guards::of(AnnOnly::class));
        $isOpen = static fn(int $visitor): bool => $opened?->isOpenFor($feature, self::visitor($visitor)) === true;

        return array_values(array_filter(range(1, self::VISITORS), $isOpen));
    }
}
