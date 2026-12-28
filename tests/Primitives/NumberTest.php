<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Number;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class NumberTest extends TestCase
{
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

    #[TestWith([''])]
    #[TestWith(['1,25'])]
    #[TestWith(['1.'])]
    #[TestWith(['.5'])]
    #[TestWith(['01.5'])]
    #[TestWith(['1e3'])]
    #[TestWith(['+1'])]
    #[TestWith(["1.25\n"])]
    public function testRefusesWhatIsNotANumber(string $value): void
    {
        $this->expectExceptionObject(new Invalid('invalid_number', 'A number is written as 12 or 1.5, with a point before its decimals.'));

        new Number($value);
    }

    public function testHasAtMostOneHundredDigits(): void
    {
        $longest = str_repeat('9', 60) . '.' . str_repeat('9', 40);
        self::assertSame($longest, new Number($longest)->value);

        $this->expectExceptionObject(new Invalid('invalid_number', 'A number has at most 100 digits.'));

        new Number("{$longest}9");
    }

    public function testRefusesAResultThatIsTooLong(): void
    {
        $largest = new Number(str_repeat('9', 100));

        $this->expectExceptionObject(new Invalid('invalid_number', 'A number has at most 100 digits.'));

        $largest->plus(new Number('1'));
    }

    public function testCompares(): void
    {
        self::assertTrue(new Number('9')->isLessThan(new Number('10')));
        self::assertFalse(new Number('2')->isLessThan(new Number('2.0')));
        self::assertFalse(new Number('-1')->isLessThan(new Number('-2')));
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
}
