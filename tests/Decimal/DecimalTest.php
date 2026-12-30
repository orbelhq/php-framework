<?php

declare(strict_types=1);

namespace Orbel\Tests\Decimal;

use Orbel\Decimal\Decimal;
use Orbel\Decimal\InvalidDecimal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RoundingMode;
use TypeError;

final class DecimalTest extends TestCase
{
    #[TestDox('Writes $received as $written')]
    #[TestWith(['12', '12'])]
    #[TestWith(['1.250', '1.25'])]
    #[TestWith(['12.000', '12'])]
    #[TestWith(['100', '100'])]
    #[TestWith(['0.005', '0.005'])]
    #[TestWith(['-0.5', '-0.5'])]
    #[TestWith(['-0.00', '0'])]
    public function testWritesANumberInOneWay(string $received, string $written): void
    {
        self::assertSame($written, new Decimal($received)->value);
    }

    public function testTakesAWholeNumberOfPhp(): void
    {
        self::assertSame('-9223372036854775808', new Decimal(PHP_INT_MIN)->value);
    }

    #[TestWith([0.3])]
    #[TestWith([2.0])]
    public function testRefusesAFloatInsteadOfCuttingItsDecimals(float $value): void
    {
        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('A float has already lost digits.');

        new ReflectionClass(Decimal::class)->newInstance($value);
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['1,25'], 'a comma')]
    #[TestWith(['1.'], 'no digit after the point')]
    #[TestWith(['.5'], 'no digit before the point')]
    #[TestWith(['01.5'], 'a zero in front')]
    #[TestWith(['1e3'], 'an exponent')]
    #[TestWith(['+1'], 'a plus sign')]
    #[TestWith(["1.25\n"], 'a line after')]
    public function testRefusesWhatIsNotANumber(string $value): void
    {
        $this->expectException(InvalidDecimal::class);
        $this->expectExceptionMessage('A number is written as 12 or 1.5, with a point before its decimals.');

        new Decimal($value);
    }

    public function testHasAtMostOneHundredDigits(): void
    {
        $longest = str_repeat('9', 60) . '.' . str_repeat('9', 40);
        self::assertSame($longest, new Decimal($longest)->value);

        $this->expectExceptionObject(new InvalidDecimal('A number has at most 100 digits.'));

        new Decimal("{$longest}9");
    }

    public function testRefusesAResultThatIsTooLong(): void
    {
        $largest = new Decimal(str_repeat('9', 100));

        $this->expectExceptionObject(new InvalidDecimal('A number has at most 100 digits.'));

        $largest->plus(new Decimal('1'));
    }

    public function testComparesTwoNumbers(): void
    {
        self::assertTrue(new Decimal('9')->isLessThan(new Decimal('10')));
        self::assertFalse(new Decimal('2')->isLessThan(new Decimal('2.0')));
        self::assertFalse(new Decimal('-1')->isLessThan(new Decimal('-2')));
        self::assertTrue(new Decimal('10')->isGreaterThan(new Decimal('9')));
        self::assertFalse(new Decimal('2')->isGreaterThan(new Decimal('2.0')));
    }

    public function testSortsAList(): void
    {
        $numbers = [new Decimal('10'), new Decimal('-1'), new Decimal('9.5')];
        usort($numbers, static fn(Decimal $one, Decimal $other): int => $one->compareTo($other));

        self::assertSame(['-1', '9.5', '10'], array_column($numbers, 'value'));
    }

    public function testKnowsZeroAndAWholeNumber(): void
    {
        self::assertTrue(new Decimal('0.00')->isZero());
        self::assertFalse(new Decimal('0.01')->isZero());
        self::assertTrue(new Decimal('2.0')->isWhole());
        self::assertFalse(new Decimal('2.5')->isWhole());
    }

    public function testKnowsAnEqualNumberEvenWhenItIsVeryLarge(): void
    {
        self::assertTrue(new Decimal('1.50')->equals(new Decimal('1.5')));
        self::assertFalse(new Decimal('100000000000000000001')->equals(new Decimal('100000000000000000002')));
    }

    public function testKnowsWhatIsBelowZero(): void
    {
        self::assertTrue(new Decimal('-0.001')->isNegative());
        self::assertFalse(new Decimal('-0.000')->isNegative());
    }

    #[TestDox('Rounds 0.025 to $positive and -0.025 to $negative with $rounding')]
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
        $divisor = new Decimal('40');

        self::assertSame($positive, new Decimal('0.025')->rounded(2, $rounding)->value);
        self::assertSame($negative, new Decimal('-0.025')->rounded(2, $rounding)->value);
        self::assertSame($positive, new Decimal('1')->dividedBy($divisor, 2, $rounding)->value);
        self::assertSame($negative, new Decimal('-1')->dividedBy($divisor, 2, $rounding)->value);
    }

    public function testChangesTheSign(): void
    {
        self::assertSame('-1.5', new Decimal('1.5')->negated()->value);
        self::assertSame('1.5', new Decimal('-1.5')->absolute()->value);
        self::assertSame('0', new Decimal(0)->negated()->value);
    }
}
