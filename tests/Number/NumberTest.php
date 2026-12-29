<?php

declare(strict_types=1);

namespace Orbel\Tests\Number;

use Orbel\Number\InvalidNumber;
use Orbel\Number\Number;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RoundingMode;
use TypeError;

final class NumberTest extends TestCase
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
        self::assertSame($written, new Number($received)->value);
    }

    public function testTakesAWholeNumberOfPhp(): void
    {
        self::assertSame('-9223372036854775808', new Number(PHP_INT_MIN)->value);
    }

    #[TestWith([0.3])]
    #[TestWith([2.0])]
    public function testRefusesAFloatInsteadOfCuttingItsDecimals(float $value): void
    {
        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('A float has already lost digits.');

        new ReflectionClass(Number::class)->newInstance($value);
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
        $this->expectException(InvalidNumber::class);
        $this->expectExceptionMessage('A number is written as 12 or 1.5, with a point before its decimals.');

        new Number($value);
    }

    public function testHasAtMostOneHundredDigits(): void
    {
        $longest = str_repeat('9', 60) . '.' . str_repeat('9', 40);
        self::assertSame($longest, new Number($longest)->value);

        $this->expectExceptionObject(new InvalidNumber('A number has at most 100 digits.'));

        new Number("{$longest}9");
    }

    public function testRefusesAResultThatIsTooLong(): void
    {
        $largest = new Number(str_repeat('9', 100));

        $this->expectExceptionObject(new InvalidNumber('A number has at most 100 digits.'));

        $largest->plus(new Number('1'));
    }

    public function testComparesTwoNumbers(): void
    {
        self::assertTrue(new Number('9')->isLessThan(new Number('10')));
        self::assertFalse(new Number('2')->isLessThan(new Number('2.0')));
        self::assertFalse(new Number('-1')->isLessThan(new Number('-2')));
        self::assertTrue(new Number('10')->isGreaterThan(new Number('9')));
        self::assertFalse(new Number('2')->isGreaterThan(new Number('2.0')));
    }

    public function testSortsAList(): void
    {
        $numbers = [new Number('10'), new Number('-1'), new Number('9.5')];
        usort($numbers, static fn(Number $one, Number $other): int => $one->compareTo($other));

        self::assertSame(['-1', '9.5', '10'], array_column($numbers, 'value'));
    }

    public function testKnowsZeroAndAWholeNumber(): void
    {
        self::assertTrue(new Number('0.00')->isZero());
        self::assertFalse(new Number('0.01')->isZero());
        self::assertTrue(new Number('2.0')->isWhole());
        self::assertFalse(new Number('2.5')->isWhole());
    }

    public function testKnowsAnEqualNumberEvenWhenItIsVeryLarge(): void
    {
        self::assertTrue(new Number('1.50')->equals(new Number('1.5')));
        self::assertFalse(new Number('100000000000000000001')->equals(new Number('100000000000000000002')));
    }

    public function testKnowsWhatIsBelowZero(): void
    {
        self::assertTrue(new Number('-0.001')->isNegative());
        self::assertFalse(new Number('-0.000')->isNegative());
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
        $divisor = new Number('40');

        self::assertSame($positive, new Number('0.025')->rounded(2, $rounding)->value);
        self::assertSame($negative, new Number('-0.025')->rounded(2, $rounding)->value);
        self::assertSame($positive, new Number('1')->dividedBy($divisor, 2, $rounding)->value);
        self::assertSame($negative, new Number('-1')->dividedBy($divisor, 2, $rounding)->value);
    }

    public function testChangesTheSign(): void
    {
        self::assertSame('-1.5', new Number('1.5')->negated()->value);
        self::assertSame('1.5', new Number('-1.5')->absolute()->value);
        self::assertSame('0', new Number(0)->negated()->value);
    }
}
