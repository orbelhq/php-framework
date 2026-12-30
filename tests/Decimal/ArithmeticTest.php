<?php

declare(strict_types=1);

namespace Orbel\Tests\Decimal;

use DivisionByZeroError;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Decimal\InvalidDecimal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class ArithmeticTest extends TestCase
{
    #[TestDox('Adds $one and $other, that a float adds wrong, into $sum')]
    #[TestWith(['0.1', '0.2', '0.3'])]
    #[TestWith(['0.01', '0.05', '0.06'])]
    #[TestWith(['1.1', '2.2', '3.3'])]
    #[TestWith(['-0.3', '0.1', '-0.2'])]
    public function testAddsWithoutALoss(string $one, string $other, string $sum): void
    {
        self::assertNotSame((float) $sum, (float) $one + (float) $other);
        self::assertSame($sum, new Decimal($one)->plus(new Decimal($other))->value);
    }

    public function testAddsTheCentsOfAPrice(): void
    {
        self::assertSame('0.04', new Decimal('0.01')->plus(new Decimal('0.03'))->value);
    }

    public function testAddsAThousandTimesWithoutDrifting(): void
    {
        self::assertSame('10', Decimal::sum(array_fill(0, 1_000, new Decimal('0.01')))->value);
    }

    public function testKeepsTheSmallestDigitNextToAVeryLargeNumber(): void
    {
        $large = str_repeat('9', 82);
        $smallest = '0.000000000000000001';
        $sum = new Decimal($large)->plus(new Decimal($smallest));

        self::assertSame("{$large}.000000000000000001", $sum->value);
        self::assertSame($smallest, $sum->minus(new Decimal($large))->value);
    }

    public function testMultipliesTwoVeryLargeNumbers(): void
    {
        $large = new Decimal(str_repeat('9', 50));

        self::assertSame(str_repeat('9', 49) . '8' . str_repeat('0', 49) . '1', $large->times($large)->value);
    }

    public function testSubtractsWithoutALoss(): void
    {
        self::assertSame('-1.25', new Decimal('1')->minus(new Decimal('2.25'))->value);
        self::assertSame('0', new Decimal('1.5')->minus(new Decimal('1.5'))->value);
    }

    public function testCalculatesWithVeryLargeNumbers(): void
    {
        $large = new Decimal('123456789012345678901234567890.125');

        self::assertSame('123456789012345678901234567891.125', $large->plus(new Decimal('1'))->value);
        self::assertSame('22222222022222222202222222220.2225', $large->times(new Decimal('0.18'))->value);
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
        self::assertSame('1.795856', new Decimal('1.05')->power(12, 6, RoundingMode::HalfEven)->value);
        self::assertSame('1', new Decimal('7')->power(0, 0, RoundingMode::HalfEven)->value);
    }

    public function testCalculatesAPowerThatAnIntegerCannotHold(): void
    {
        $large = new Decimal(2)->power(100, 0, RoundingMode::HalfEven);

        self::assertSame('1267650600228229401496703205376', $large->value);
    }

    public function testRefusesAPowerThatWouldTakeTooLong(): void
    {
        $this->expectExceptionObject(new InvalidDecimal('This power is too large to be calculated.'));

        new Decimal('1.000000001')->power(1_000_000, 2, RoundingMode::HalfEven);
    }

    public function testRefusesANegativePower(): void
    {
        $this->expectException(LogicException::class);

        new Decimal(2)->power(-1, 2, RoundingMode::HalfEven);
    }

    #[TestDox('Divides $divided by $divisor and leaves $remainder')]
    #[TestWith(['10', '3', '1'])]
    #[TestWith(['-7', '3', '-1'])]
    #[TestWith(['5.5', '2', '1.5'])]
    public function testGivesTheRemainder(string $divided, string $divisor, string $remainder): void
    {
        self::assertSame($remainder, new Decimal($divided)->remainder(new Decimal($divisor))->value);
    }

    public function testAddsAList(): void
    {
        self::assertSame('0.6', Decimal::sum([new Decimal('0.1'), new Decimal('0.2'), new Decimal('0.3')])->value);
        self::assertSame('0', Decimal::sum([])->value);
    }

    private static function divide(string $divided, string $divisor, RoundingMode $rounding): string
    {
        return new Decimal($divided)->dividedBy(new Decimal($divisor), 2, $rounding)->value;
    }
}
