<?php

declare(strict_types=1);

namespace Orbel\Tests\Number;

use LogicException;
use Orbel\Number\Number;
use Orbel\Number\Shares;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SharesTest extends TestCase
{
    /**
     * @param list<int> $weights
     * @param list<string> $expected
     */
    #[TestWith(['100', [1, 1, 1], ['33.34', '33.33', '33.33']], 'three equal shares')]
    #[TestWith(['0.05', [70, 30], ['0.04', '0.01']], 'two unequal shares')]
    #[TestWith(['0.01', [0, 1, 1], ['0', '0.01', '0']], 'a share of nothing')]
    #[TestWith(['-100', [1, 1, 1], ['-33.34', '-33.33', '-33.33']], 'a debt')]
    #[TestWith(['0', [1, 1], ['0', '0']], 'nothing to share')]
    public function testSharesWithoutLosingTheSmallestUnit(string $whole, array $weights, array $expected): void
    {
        $shares = new Shares($weights)->of(new Number($whole), 2);

        self::assertSame($expected, array_map(static fn(Number $share): string => $share->value, $shares));
        self::assertSame($whole, Number::sum($shares)->value);
    }

    public function testSharesAMoneyWithoutDecimals(): void
    {
        self::assertSame(['334', '333', '333'], array_column(new Shares([1, 1, 1])->of(new Number(1_000), 0), 'value'));
    }

    /** @param list<int> $weights */
    #[TestWith([[]], 'no share')]
    #[TestWith([[0, 0]], 'only shares of nothing')]
    #[TestWith([[2, -1]], 'a share below zero')]
    public function testRefusesWrongWeights(array $weights): void
    {
        $this->expectException(LogicException::class);

        new Shares($weights);
    }

    public function testRefusesANumberThatTheSharesCannotKeep(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('0.005 has more than 2 decimals. Round it before it is shared.');

        new Shares([1, 1])->of(new Number('0.005'), 2);
    }
}
