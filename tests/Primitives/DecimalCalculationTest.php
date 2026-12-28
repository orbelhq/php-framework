<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use LogicException;
use Orbel\Kernel\Primitives\Decimal;
use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\ExchangeRate;
use Orbel\Kernel\Tests\Primitives\Parcels\TaxRate;
use Orbel\Kernel\Tests\Primitives\Parcels\Weight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class DecimalCalculationTest extends TestCase
{
    private const string LARGEST = '999999999999999.999';

    public function testAddsWithoutALoss(): void
    {
        self::assertEquals(new Weight('0.300'), new Weight('0.1')->plus(new Weight('0.2')));
        self::assertEquals(new Weight('-0.100'), new Weight('0.1')->plus(new Weight('-0.2')));
    }

    public function testSubtractsBelowZero(): void
    {
        self::assertEquals(new Weight('-1.250'), new Weight('1')->minus(new Weight('2.25')));
    }

    public function testCompares(): void
    {
        self::assertTrue(new Weight('-2')->isLessThan(new Weight('1.999')));
        self::assertFalse(new Weight('2')->isLessThan(new Weight('2.000')));
        self::assertFalse(new Weight('2.001')->isLessThan(new Weight('2')));
    }

    public function testRefusesToMixTwoKindsOfNumbers(): void
    {
        $this->expectExceptionObject(new LogicException(Weight::class . ' and ' . TaxRate::class . ' are different numbers.'));

        new Weight('1')->plus(new TaxRate('1'));
    }

    #[DataProvider('ties')]
    public function testRoundsAsWritten(RoundingMode $rounding, string $positive, string $negative): void
    {
        $half = new ExchangeRate('0.5');

        self::assertSame($positive, new Weight('0.005')->times($half, $rounding)->value);
        self::assertSame($negative, new Weight('-0.005')->times($half, $rounding)->value);
    }

    /** @return iterable<string, array{RoundingMode, string, string}> 0.0025 and its opposite, with three digits */
    public static function ties(): iterable
    {
        yield 'half away from zero' => [RoundingMode::HalfAwayFromZero, '0.003', '-0.003'];
        yield 'half towards zero' => [RoundingMode::HalfTowardsZero, '0.002', '-0.002'];
        yield 'half to the even' => [RoundingMode::HalfEven, '0.002', '-0.002'];
        yield 'half to the odd' => [RoundingMode::HalfOdd, '0.003', '-0.003'];
        yield 'away from zero' => [RoundingMode::AwayFromZero, '0.003', '-0.003'];
        yield 'towards zero' => [RoundingMode::TowardsZero, '0.002', '-0.002'];
        yield 'up' => [RoundingMode::PositiveInfinity, '0.003', '-0.002'];
        yield 'down' => [RoundingMode::NegativeInfinity, '0.002', '-0.003'];
    }

    public function testMultipliesTheLargestNumbersExactly(): void
    {
        $largest = new Weight(self::LARGEST);

        self::assertSame(self::LARGEST, $largest->times(new ExchangeRate('1'), RoundingMode::HalfEven)->value);
        self::assertSame('999000000000.000', $largest->times(new ExchangeRate('0.000999'), RoundingMode::HalfEven)->value);
        self::assertSame('999999999999.999999', new ExchangeRate('0.001')->times($largest, RoundingMode::HalfEven)->value);
    }

    /** @param callable(Decimal): Decimal $calculation */
    #[DataProvider('tooLarge')]
    public function testRefusesAResultThatIsTooLarge(callable $calculation): void
    {
        $this->expectExceptionObject(new Invalid('invalid_number', 'This number is too large.'));

        $calculation(new Weight(self::LARGEST));
    }

    /** @return iterable<string, array{callable(Decimal): Decimal}> */
    public static function tooLarge(): iterable
    {
        yield 'sum' => [static fn(Decimal $largest): Decimal => $largest->plus(new Weight('0.001'))];
        yield 'difference' => [static fn(Decimal $largest): Decimal => new Weight('-0.001')->minus($largest)];
        yield 'product' => [static fn(Decimal $largest): Decimal => $largest->times($largest, RoundingMode::TowardsZero)];
        yield 'product just above' => [static fn(Decimal $largest): Decimal => $largest->times(new ExchangeRate('1.000001'), RoundingMode::TowardsZero)];
    }
}
