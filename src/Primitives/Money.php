<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use RoundingMode;

/** An amount in the smallest unit of its currency, such as cents. */
final readonly class Money
{
    /** Below 2^53: a program that reads the numbers of JSON as `float`, such as JavaScript, loses nothing. */
    private const int LARGEST = 1_000_000_000_000_000;

    private const int MOST_PARTS = 1_000;

    private const string CODE = 'invalid_money';

    public function __construct(public int $amount, public string $currency)
    {
        Invalid::when($amount < 0 || $amount > self::LARGEST, self::CODE, 'An amount is between 0 and ' . self::LARGEST . '.');
        Invalid::when(preg_match('/\A[A-Z]{3}\z/', $currency) !== 1, self::CODE, 'A currency has three capital letters, such as EUR.');
    }

    public function plus(self $other): self
    {
        Invalid::when($other->currency !== $this->currency, self::CODE, 'Two currencies cannot be added.');

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function times(int $quantity): self
    {
        Invalid::when($quantity < 0, self::CODE, 'An amount is multiplied by 0 or more.');

        return new self(self::product($this->amount, $quantity), $this->currency);
    }

    /**
     * No cent is lost: the first parts have one more.
     *
     * @return list<self>
     */
    public function split(int $parts): array
    {
        Invalid::when($parts < 1 || $parts > self::MOST_PARTS, self::CODE, 'An amount is shared in 1 to ' . self::MOST_PARTS . ' parts.');

        $share = intdiv($this->amount, $parts);
        $remaining = $this->amount % $parts;

        return array_map(
            fn(int $place): self => new self($place <= $remaining ? $share + 1 : $share, $this->currency),
            range(1, $parts),
        );
    }

    /** A part of this amount, such as a tax. */
    public function rate(Decimal $rate, RoundingMode $rounding): self
    {
        Invalid::when($rate->units < 0, self::CODE, 'A rate of an amount is not negative.');

        // Cut in two, because the whole product can be larger than an integer.
        $scale = $rate::scale();
        $large = self::product(intdiv($this->amount, $scale), $rate->units);
        $small = $this->amount % $scale * $rate->units;
        $quotient = new Quotient($large + intdiv($small, $scale), $small % $scale, $scale);

        return new self($quotient->rounded($rounding), $this->currency);
    }

    private static function product(int $amount, int $quantity): int
    {
        $isTooLarge = $amount > 0 && $quantity > intdiv(self::LARGEST, $amount);
        Invalid::when($isTooLarge, self::CODE, 'This amount is too large.');

        return $amount * $quantity;
    }
}
