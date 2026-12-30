<?php

declare(strict_types=1);

namespace Orbel\Tests\Decimal;

use LogicException;
use Orbel\Decimal\Decimal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SplittingTest extends TestCase
{
    /**
     * @param list<int> $weights
     * @param list<string> $expected
     */
    #[TestWith(['100', [1, 1, 1], ['33.34', '33.33', '33.33']], 'three equal parts')]
    #[TestWith(['0.05', [70, 30], ['0.04', '0.01']], 'two unequal parts')]
    #[TestWith(['0.01', [0, 1, 1], ['0', '0.01', '0']], 'a part of nothing')]
    #[TestWith(['-100', [1, 1, 1], ['-33.34', '-33.33', '-33.33']], 'a debt')]
    #[TestWith(['0', [1, 1], ['0', '0']], 'nothing to split')]
    public function testSplitsWithoutLosingTheSmallestUnit(string $whole, array $weights, array $expected): void
    {
        $parts = new Decimal($whole)->split($weights, places: 2);

        self::assertSame($expected, array_map(static fn(Decimal $part): string => $part->value, $parts));
        self::assertSame($whole, Decimal::sum($parts)->value);
    }

    public function testSplitsAMoneyWithoutDecimals(): void
    {
        $parts = new Decimal(1_000)->split([1, 1, 1], places: 0);

        self::assertSame(['334', '333', '333'], array_column($parts, 'value'));
    }

    public function testSplitsByWeightsWhoseSumIsLargerThanAnInt(): void
    {
        $parts = new Decimal(10)->split([PHP_INT_MAX, PHP_INT_MAX], places: 0);

        self::assertSame(['5', '5'], array_column($parts, 'value'));
    }

    public function testSplitsTheLongestNumber(): void
    {
        $parts = new Decimal(str_repeat('9', 100))->split([70, 30], places: 0);

        self::assertSame(['7' . str_repeat('0', 99), '2' . str_repeat('9', 99)], array_column($parts, 'value'));
    }

    public function testSplitsIntoTheLongestParts(): void
    {
        $parts = new Decimal(20)->split([1, 1, 1], places: 99);

        $sixes = str_repeat('6', 98);
        self::assertSame(["6.{$sixes}7", "6.{$sixes}7", "6.{$sixes}6"], array_column($parts, 'value'));
    }

    /** @param list<int> $weights */
    #[TestWith([[]], 'no part')]
    #[TestWith([[0, 0]], 'only parts of nothing')]
    #[TestWith([[2, -1]], 'a part below zero')]
    public function testRefusesWrongWeights(array $weights): void
    {
        $this->expectException(LogicException::class);

        new Decimal(1)->split($weights, places: 2);
    }

    public function testRefusesANumberThatThePartsCannotKeep(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('0.005 has more than 2 decimals. Round it before it is split.');

        new Decimal('0.005')->split([1, 1], places: 2);
    }
}
