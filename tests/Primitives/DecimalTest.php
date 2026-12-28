<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use LogicException;
use Orbel\Kernel\Primitives\Decimal;
use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\ExchangeRate;
use Orbel\Kernel\Tests\Primitives\Parcels\TooPreciseNumber;
use Orbel\Kernel\Tests\Primitives\Parcels\UnfinishedNumber;
use Orbel\Kernel\Tests\Primitives\Parcels\Weight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecimalTest extends TestCase
{
    #[DataProvider('goodNumbers')]
    public function testWritesANumberWithAllItsDigits(string $received, string $written): void
    {
        self::assertSame($written, new Weight($received)->value);
    }

    /** @return iterable<string, array{string, string}> */
    public static function goodNumbers(): iterable
    {
        yield 'complete' => ['1.250', '1.250'];
        yield 'with fewer digits' => ['1.25', '1.250'];
        yield 'without a point' => ['12', '12.000'];
        yield 'zero' => ['0', '0.000'];
        yield 'zero has no sign' => ['-0.000', '0.000'];
        yield 'smaller than one' => ['0.005', '0.005'];
        yield 'negative' => ['-0.5', '-0.500'];
        yield 'what a float loses' => ['0.1', '0.100'];
        yield 'the largest' => ['999999999999999.999', '999999999999999.999'];
        yield 'the smallest' => ['-999999999999999.999', '-999999999999999.999'];
    }

    #[DataProvider('wrongNumbers')]
    public function testRefusesAWrongNumber(string $value): void
    {
        $this->expectExceptionObject(new Invalid('invalid_number', 'A number is written as 1.500, with at most 3 digits after the point.'));

        new Weight($value);
    }

    /** @return iterable<string, array{string}> */
    public static function wrongNumbers(): iterable
    {
        yield 'empty' => [''];
        yield 'one digit too many' => ['1.2505'];
        yield 'a comma' => ['1,25'];
        yield 'a point alone' => ['1.'];
        yield 'nothing before the point' => ['.5'];
        yield 'zeros before' => ['01.5'];
        yield 'an exponent' => ['1e3'];
        yield 'a plus' => ['+1'];
        yield 'a line after' => ["1.250\n"];
    }

    #[DataProvider('largeNumbers')]
    public function testRefusesANumberThatIsTooLarge(string $value): void
    {
        $this->expectExceptionObject(new Invalid('invalid_number', 'This number is too large.'));

        new Weight($value);
    }

    /** @return iterable<string, array{string}> */
    public static function largeNumbers(): iterable
    {
        yield 'just above' => ['1000000000000000'];
        yield 'just below' => ['-1000000000000000'];
        yield 'larger than an integer' => [str_repeat('9', 40)];
    }

    public function testKeepsEighteenDigitsWithSixPlaces(): void
    {
        self::assertSame('999999999999.999999', new ExchangeRate('999999999999.999999')->value);
        $this->expectExceptionObject(new Invalid('invalid_number', 'This number is too large.'));

        new ExchangeRate('1000000000000');
    }

    public function testCountsItsUnitsForAnExactCalculation(): void
    {
        self::assertSame(1_250, new Weight('1.25')->units);
        self::assertSame(-999_999_999_999_999_999, new Weight('-999999999999999.999')->units);
    }

    /** @param class-string<Decimal> $type */
    #[DataProvider('wrongTypes')]
    public function testRefusesATypeWithoutAGoodNumberOfPlaces(string $type): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($type . '::PLACES is between 1 and 6.');

        new $type('1');
    }

    /** @return iterable<string, array{class-string<Decimal>}> */
    public static function wrongTypes(): iterable
    {
        yield 'none' => [UnfinishedNumber::class];
        yield 'too many' => [TooPreciseNumber::class];
    }
}
