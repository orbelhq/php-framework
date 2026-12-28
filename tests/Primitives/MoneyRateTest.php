<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Money;
use Orbel\Kernel\Tests\Primitives\Parcels\ExchangeRate;
use Orbel\Kernel\Tests\Primitives\Parcels\TaxRate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class MoneyRateTest extends TestCase
{
    public function testTakesATax(): void
    {
        $tax = new Money(1_999, 'EUR')->rate(new TaxRate('0.2'), RoundingMode::HalfAwayFromZero);

        self::assertEquals(new Money(400, 'EUR'), $tax);
    }

    /** Amounts of 5, 15, 25, 11, 19, 20, -5, -15 and -11 cents, at one tenth. */
    #[DataProvider('roundings')]
    public function testRoundsAsWritten(RoundingMode $rounding, string $expected): void
    {
        $rate = new TaxRate('0.1');
        $rounded = array_map(
            static fn(int $amount): int => new Money($amount, 'EUR')->rate($rate, $rounding)->amount,
            [5, 15, 25, 11, 19, 20, -5, -15, -11],
        );

        self::assertSame($expected, implode(' ', $rounded));
    }

    /** @return iterable<string, array{RoundingMode, string}> */
    public static function roundings(): iterable
    {
        yield 'half away from zero' => [RoundingMode::HalfAwayFromZero, '1 2 3 1 2 2 -1 -2 -1'];
        yield 'half towards zero' => [RoundingMode::HalfTowardsZero, '0 1 2 1 2 2 0 -1 -1'];
        yield 'half even' => [RoundingMode::HalfEven, '0 2 2 1 2 2 0 -2 -1'];
        yield 'half odd' => [RoundingMode::HalfOdd, '1 1 3 1 2 2 -1 -1 -1'];
        yield 'towards zero' => [RoundingMode::TowardsZero, '0 1 2 1 1 2 0 -1 -1'];
        yield 'away from zero' => [RoundingMode::AwayFromZero, '1 2 3 2 2 2 -1 -2 -2'];
        yield 'down' => [RoundingMode::NegativeInfinity, '0 1 2 1 1 2 -1 -2 -2'];
        yield 'up' => [RoundingMode::PositiveInfinity, '1 2 3 2 2 2 0 -1 -1'];
    }

    public function testKeepsEveryCentOfALargeAmount(): void
    {
        $tax = new Money(999_999_999_999_999, 'EUR')->rate(new TaxRate('0.9999'), RoundingMode::HalfEven);

        self::assertSame(999_900_000_000_000 - 1, $tax->amount);
    }

    public function testCalculatesWithTheLargestRate(): void
    {
        $exchanged = new Money(999_999, 'EUR')->rate(new ExchangeRate('1000000'), RoundingMode::HalfEven);

        self::assertSame(999_999_000_000, $exchanged->amount);
    }

    public function testTakesANegativeRate(): void
    {
        $change = new Money(1_999, 'EUR')->rate(new TaxRate('-0.2'), RoundingMode::HalfAwayFromZero);

        self::assertEquals(new Money(-400, 'EUR'), $change);
    }

    public function testRefusesARateThatGivesTooMuch(): void
    {
        $this->expectExceptionObject(new Invalid('invalid_money', 'This amount is too large.'));

        new Money(1_000_000_000_000_000, 'EUR')->rate(new TaxRate('100000000'), RoundingMode::HalfEven);
    }
}
