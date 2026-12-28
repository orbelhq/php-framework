<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Number;

use DivisionByZeroError;
use LogicException;
use Orbel\Kernel\Domain\Error\Invalid;
use Orbel\Kernel\Number\Number;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class NumberCalculationTest extends TestCase
{
    public function testAddsAndSubtractsWithoutALoss(): void
    {
        self::assertSame('0.3', new Number('0.1')->plus(new Number('0.2'))->value);
        self::assertSame('-1.25', new Number('1')->minus(new Number('2.25'))->value);
        self::assertSame('0', new Number('1.5')->minus(new Number('1.5'))->value);
    }

    public function testCalculatesWithVeryLargeNumbers(): void
    {
        $large = new Number('123456789012345678901234567890.125');

        self::assertSame('123456789012345678901234567891.125', $large->plus(new Number('1'))->value);
        self::assertSame('22222222022222222202222222220.2225', $large->times(new Number('0.18'))->value);
    }

    #[TestWith([RoundingMode::HalfAwayFromZero, '0.03', '-0.03'])]
    #[TestWith([RoundingMode::HalfTowardsZero, '0.02', '-0.02'])]
    #[TestWith([RoundingMode::HalfEven, '0.02', '-0.02'])]
    #[TestWith([RoundingMode::HalfOdd, '0.03', '-0.03'])]
    #[TestWith([RoundingMode::AwayFromZero, '0.03', '-0.03'])]
    #[TestWith([RoundingMode::TowardsZero, '0.02', '-0.02'])]
    #[TestWith([RoundingMode::PositiveInfinity, '0.03', '-0.02'])]
    #[TestWith([RoundingMode::NegativeInfinity, '0.02', '-0.03'])]
    public function testRoundsAsWritten(RoundingMode $rounding, string $positive, string $negative): void
    {
        $divisor = new Number('40');

        self::assertSame($positive, new Number('0.025')->rounded(2, $rounding)->value);
        self::assertSame($negative, new Number('-0.025')->rounded(2, $rounding)->value);
        self::assertSame($positive, new Number('1')->dividedBy($divisor, 2, $rounding)->value);
        self::assertSame($negative, new Number('-1')->dividedBy($divisor, 2, $rounding)->value);
    }

    #[TestWith(['10', '3', '3.33'])]
    #[TestWith(['2', '3', '0.67'])]
    #[TestWith(['6', '3', '2'])]
    #[TestWith(['0', '3', '0'])]
    #[TestWith(['-2', '-3', '0.67'])]
    public function testDivides(string $divided, string $divisor, string $quotient): void
    {
        self::assertSame($quotient, new Number($divided)->dividedBy(new Number($divisor), 2, RoundingMode::HalfEven)->value);
    }

    /** 0.0250001 is a little more than the half, which only its last digit says. */
    public function testRoundsADivisionWithTheDigitsThatItDoesNotShow(): void
    {
        self::assertSame('0.03', new Number('2.50001')->dividedBy(new Number('100'), 2, RoundingMode::HalfEven)->value);
        self::assertSame('-0.03', new Number('2.50001')->dividedBy(new Number('-100'), 2, RoundingMode::HalfTowardsZero)->value);
        self::assertSame('0.01', new Number('1')->dividedBy(new Number('1000000'), 2, RoundingMode::PositiveInfinity)->value);
        self::assertSame('-0.01', new Number('-1')->dividedBy(new Number('1000000'), 2, RoundingMode::NegativeInfinity)->value);
    }

    public function testRefusesToDivideByZero(): void
    {
        $this->expectException(DivisionByZeroError::class);

        new Number('1')->dividedBy(new Number('0'), 2, RoundingMode::HalfEven);
    }

    public function testCalculatesAPower(): void
    {
        self::assertSame('1.795856', new Number('1.05')->power(12, 6, RoundingMode::HalfEven)->value);
        self::assertSame('1', new Number('7')->power(0, 0, RoundingMode::HalfEven)->value);
        self::assertSame('1267650600228229401496703205376', new Number(2)->power(100, 0, RoundingMode::HalfEven)->value);
    }

    public function testRefusesAPowerThatWouldTakeTooLong(): void
    {
        $this->expectExceptionObject(new Invalid('invalid_number', 'This power is too large to be calculated.'));

        new Number('1.000000001')->power(1_000_000, 2, RoundingMode::HalfEven);
    }

    public function testRefusesANegativePower(): void
    {
        $this->expectException(LogicException::class);

        new Number(2)->power(-1, 2, RoundingMode::HalfEven);
    }

    #[TestWith(['10', '3', '1'])]
    #[TestWith(['-7', '3', '-1'])]
    #[TestWith(['5.5', '2', '1.5'])]
    public function testGivesTheRemainder(string $divided, string $divisor, string $remainder): void
    {
        self::assertSame($remainder, new Number($divided)->remainder(new Number($divisor))->value);
    }

    public function testChangesTheSign(): void
    {
        self::assertSame(['-1.5', '1.5', '0'], [new Number('1.5')->negated()->value, new Number('-1.5')->absolute()->value, new Number(0)->negated()->value]);
    }

    public function testAddsAList(): void
    {
        self::assertSame('0.6', Number::sum([new Number('0.1'), new Number('0.2'), new Number('0.3')])->value);
        self::assertSame('0', Number::sum([])->value);
    }
}
