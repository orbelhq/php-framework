<?php

declare(strict_types=1);

namespace Orbel\Tests\Number;

use Closure;
use LogicException;
use Orbel\Number\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class RoundingTest extends TestCase
{
    /** @param Closure(int): string $calculation */
    #[DataProvider('calculationsThatRound')]
    public function testRefusesANumberOfDecimalsBelowZero(Closure $calculation): void
    {
        $this->expectExceptionObject(new LogicException('A result has from 0 to 99 decimals, not -1.'));

        $calculation(-1);
    }

    /** @param Closure(int): string $calculation */
    #[DataProvider('calculationsThatRound')]
    public function testRefusesMoreDecimalsThanANumberHolds(Closure $calculation): void
    {
        $this->expectExceptionObject(new LogicException('A result has from 0 to 99 decimals, not 100.'));

        $calculation(100);
    }

    /** @param Closure(int): string $calculation */
    #[DataProvider('calculationsThatRound')]
    public function testAcceptsBothEndsOfTheDecimals(Closure $calculation): void
    {
        self::assertSame(['1', '1'], [$calculation(0), $calculation(99)]);
    }

    /** @return iterable<string, array{Closure(int): string}> */
    public static function calculationsThatRound(): iterable
    {
        $one = new Number(1);

        yield 'rounded' => [static fn(int $places): string => $one->rounded($places, RoundingMode::HalfEven)->value];
        yield 'dividedBy' => [static fn(int $places): string => $one->dividedBy($one, $places, RoundingMode::HalfEven)->value];
        yield 'power' => [static fn(int $places): string => $one->power(2, $places, RoundingMode::HalfEven)->value];
        yield 'split' => [static fn(int $places): string => Number::sum($one->split([1, 1], $places))->value];
    }
}
