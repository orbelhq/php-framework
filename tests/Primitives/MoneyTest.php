<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    private const int LARGEST = 1_000_000_000_000_000;

    #[DataProvider('goodAmounts')]
    public function testKeepsAnAmountAndItsCurrency(int $amount): void
    {
        $money = new Money($amount, 'XOF');

        self::assertSame($amount, $money->amount);
        self::assertSame('XOF', $money->currency);
    }

    /** @return iterable<string, array{int}> */
    public static function goodAmounts(): iterable
    {
        yield 'nothing' => [0];
        yield 'negative' => [-250];
        yield 'the largest' => [self::LARGEST];
        yield 'the smallest' => [-self::LARGEST];
    }

    #[DataProvider('wrongAmounts')]
    public function testRefusesAnAmountThatIsTooLarge(int $amount): void
    {
        $this->expectExceptionObject(self::refusal('This amount is too large.'));

        new Money($amount, 'EUR');
    }

    /** @return iterable<string, array{int}> */
    public static function wrongAmounts(): iterable
    {
        yield 'above the largest' => [self::LARGEST + 1];
        yield 'below the smallest' => [-self::LARGEST - 1];
    }

    #[DataProvider('wrongCurrencies')]
    public function testRefusesAWrongCurrency(string $currency): void
    {
        $this->expectExceptionObject(self::refusal('A currency has three capital letters, such as EUR.'));

        new Money(1, $currency);
    }

    /** @return iterable<string, array{string}> */
    public static function wrongCurrencies(): iterable
    {
        yield 'empty' => [''];
        yield 'small letters' => ['eur'];
        yield 'a sign' => ['€'];
        yield 'a line after' => ["EUR\n"];
    }

    public function testAddsTwoAmounts(): void
    {
        $price = new Money(250, 'EUR');

        self::assertEquals(new Money(349, 'EUR'), $price->plus(new Money(99, 'EUR')));
        self::assertSame(250, $price->amount);
    }

    public function testAddsANegativeAmount(): void
    {
        self::assertEquals(new Money(-150, 'EUR'), new Money(100, 'EUR')->plus(new Money(-250, 'EUR')));
    }

    public function testRefusesToMixTwoCurrencies(): void
    {
        $this->expectExceptionObject(self::refusal('Two currencies cannot be added.'));

        new Money(1, 'EUR')->plus(new Money(1, 'USD'));
    }

    public function testRefusesASumThatIsTooLarge(): void
    {
        $this->expectException(Invalid::class);

        new Money(self::LARGEST, 'EUR')->plus(new Money(1, 'EUR'));
    }

    #[DataProvider('products')]
    public function testMultipliesAnAmount(int $amount, int $quantity, int $product): void
    {
        self::assertEquals(new Money($product, 'EUR'), new Money($amount, 'EUR')->times($quantity));
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function products(): iterable
    {
        yield 'a price and a quantity' => [250, 3, 750];
        yield 'no item' => [250, 0, 0];
        yield 'free, many times' => [0, PHP_INT_MAX, 0];
        yield 'a negative quantity' => [250, -3, -750];
        yield 'two negative numbers' => [-250, -3, 750];
        yield 'free, with the smallest quantity' => [0, PHP_INT_MIN + 1, 0];
        yield 'down to the smallest' => [intdiv(self::LARGEST, 4), -4, -self::LARGEST];
        yield 'up to the largest' => [intdiv(self::LARGEST, 4), 4, self::LARGEST];
    }

    #[DataProvider('largeQuantities')]
    public function testRefusesAProductThatIsTooLarge(int $quantity): void
    {
        $this->expectExceptionObject(self::refusal('This amount is too large.'));

        new Money(-2, 'EUR')->times($quantity);
    }

    /** @return iterable<string, array{int}> */
    public static function largeQuantities(): iterable
    {
        yield 'just too large' => [intdiv(self::LARGEST, 2) + 1];
        yield 'just too small' => [-intdiv(self::LARGEST, 2) - 1];
        yield 'larger than an integer can hold' => [PHP_INT_MAX];
        yield 'smaller than an integer can hold' => [PHP_INT_MIN];
    }

    /** @param list<int> $shares */
    #[DataProvider('shares')]
    public function testSharesAnAmountWithoutLosingACent(int $amount, int $parts, array $shares): void
    {
        $split = new Money($amount, 'EUR')->split($parts);

        self::assertEquals(array_map(static fn(int $share): Money => new Money($share, 'EUR'), $shares), $split);
    }

    /** @return iterable<string, array{int, int, list<int>}> */
    public static function shares(): iterable
    {
        yield 'the first ones have one more' => [1_000, 3, [334, 333, 333]];
        yield 'equal' => [900, 3, [300, 300, 300]];
        yield 'fewer cents than parts' => [2, 3, [1, 1, 0]];
        yield 'negative' => [-1_000, 3, [-334, -333, -333]];
        yield 'one part of the largest' => [self::LARGEST, 1, [self::LARGEST]];
    }

    public function testRefusesToShareInNoPart(): void
    {
        $this->expectExceptionObject(self::refusal('An amount is shared in one part or more.'));

        new Money(1_000, 'EUR')->split(0);
    }

    private static function refusal(string $sentence): Invalid
    {
        return new Invalid('invalid_money', $sentence);
    }
}
