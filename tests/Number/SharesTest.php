<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Number;

use LogicException;
use Orbel\Kernel\Number\Number;
use Orbel\Kernel\Number\Shares;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SharesTest extends TestCase
{
    /**
     * @param list<int> $weights
     * @param list<string> $expected
     */
    #[TestWith(['100', [1, 1, 1], ['33.34', '33.33', '33.33']])]
    #[TestWith(['0.05', [70, 30], ['0.04', '0.01']])]
    #[TestWith(['0.01', [0, 1, 1], ['0', '0.01', '0']])]
    #[TestWith(['-100', [1, 1, 1], ['-33.34', '-33.33', '-33.33']])]
    #[TestWith(['0', [1, 1], ['0', '0']])]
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
    #[TestWith([[]])]
    #[TestWith([[0, 0]])]
    #[TestWith([[2, -1]])]
    public function testRefusesWrongWeights(array $weights): void
    {
        $this->expectException(LogicException::class);

        new Shares($weights);
    }

    public function testRefusesANumberThatTheSharesCannotKeep(): void
    {
        $this->expectExceptionObject(new LogicException('0.005 has more than 2 decimals. Round it before it is shared.'));

        new Shares([1, 1])->of(new Number('0.005'), 2);
    }
}
