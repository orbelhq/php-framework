<?php

declare(strict_types=1);

namespace Orbel\Tests\Number;

use DivisionByZeroError;
use LogicException;
use Orbel\Number\InvalidNumber;
use Orbel\Number\Number;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RoundingMode;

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

    #[TestDox('Divides $divided by $divisor into $quotient')]
    #[TestWith(['10', '3', '3.33'])]
    #[TestWith(['2', '3', '0.67'])]
    #[TestWith(['6', '3', '2'])]
    #[TestWith(['0', '3', '0'])]
    #[TestWith(['-2', '-3', '0.67'])]
    public function testDivides(string $divided, string $divisor, string $quotient): void
    {
        self::assertSame($quotient, self::divide($divided, $divisor, RoundingMode::HalfEven));
    }

    /** 0.0250001 is a little more than the half, which only its last digit says. */
    public function testRoundsADivisionWithTheDigitsThatItDoesNotShow(): void
    {
        self::assertSame('0.03', self::divide('2.50001', '100', RoundingMode::HalfEven));
        self::assertSame('-0.03', self::divide('2.50001', '-100', RoundingMode::HalfTowardsZero));
        self::assertSame('0.01', self::divide('1', '1000000', RoundingMode::PositiveInfinity));
        self::assertSame('-0.01', self::divide('-1', '1000000', RoundingMode::NegativeInfinity));
    }

    public function testRefusesToDivideByZero(): void
    {
        $this->expectException(DivisionByZeroError::class);

        self::divide('1', '0', RoundingMode::HalfEven);
    }

    public function testCalculatesAPower(): void
    {
        self::assertSame('1.795856', new Number('1.05')->power(12, 6, RoundingMode::HalfEven)->value);
        self::assertSame('1', new Number('7')->power(0, 0, RoundingMode::HalfEven)->value);
    }

    public function testCalculatesAPowerThatAnIntegerCannotHold(): void
    {
        $large = new Number(2)->power(100, 0, RoundingMode::HalfEven);

        self::assertSame('1267650600228229401496703205376', $large->value);
    }

    public function testRefusesAPowerThatWouldTakeTooLong(): void
    {
        $this->expectExceptionObject(new InvalidNumber('This power is too large to be calculated.'));

        new Number('1.000000001')->power(1_000_000, 2, RoundingMode::HalfEven);
    }

    public function testRefusesANegativePower(): void
    {
        $this->expectException(LogicException::class);

        new Number(2)->power(-1, 2, RoundingMode::HalfEven);
    }

    #[TestDox('Divides $divided by $divisor and leaves $remainder')]
    #[TestWith(['10', '3', '1'])]
    #[TestWith(['-7', '3', '-1'])]
    #[TestWith(['5.5', '2', '1.5'])]
    public function testGivesTheRemainder(string $divided, string $divisor, string $remainder): void
    {
        self::assertSame($remainder, new Number($divided)->remainder(new Number($divisor))->value);
    }

    public function testChangesTheSign(): void
    {
        self::assertSame('-1.5', new Number('1.5')->negated()->value);
        self::assertSame('1.5', new Number('-1.5')->absolute()->value);
        self::assertSame('0', new Number(0)->negated()->value);
    }

    public function testAddsAList(): void
    {
        self::assertSame('0.6', Number::sum([new Number('0.1'), new Number('0.2'), new Number('0.3')])->value);
        self::assertSame('0', Number::sum([])->value);
    }

    private static function divide(string $divided, string $divisor, RoundingMode $rounding): string
    {
        return new Number($divided)->dividedBy(new Number($divisor), 2, $rounding)->value;
    }
}
