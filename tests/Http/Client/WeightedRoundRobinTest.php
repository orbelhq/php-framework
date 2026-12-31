<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\WeightedRoundRobin;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WeightedRoundRobinTest extends TestCase
{
    /** @param non-empty-array<string, int> $weights */
    #[TestWith([['A' => 1, 'B' => 1, 'C' => 1], 'ABCABC'], 'the same weights')]
    #[TestWith([['A' => 3, 'B' => 1], 'AABAAA'], 'other weights')]
    #[TestWith([['A' => 1], 'AAAAAA'], 'one service')]
    public function testGivesEachServiceItsTurn(array $weights, string $expected): void
    {
        $first = array_map(
            static fn(int $number): string => new WeightedRoundRobin($weights)->order($number)[0],
            range(0, 5),
        );

        self::assertSame($expected, implode('', $first));
    }

    public function testNamesEachServiceOnce(): void
    {
        $order = new WeightedRoundRobin(['A' => 5, 'B' => 1, 'C' => 2])->order(11);
        sort($order);

        self::assertSame(['A', 'B', 'C'], $order);
    }

    public function testSharesTheCallsOfAStoppedServiceByTheWeightsOfTheOthers(): void
    {
        $others = [];

        foreach (range(0, 35) as $number) {
            $order = new WeightedRoundRobin(['A' => 3, 'B' => 2, 'C' => 1])->order($number);
            $others[] = implode('', array_diff($order, ['A']));
        }

        self::assertSame(['BC' => 24, 'CB' => 12], array_count_values($others));
    }
}
