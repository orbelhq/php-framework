<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Http\Client\LoadBalancing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LoadBalancingTest extends TestCase
{
    public function testBeginsWithTheFirstService(): void
    {
        self::assertSame(['A', 'B', 'C'], LoadBalancing::between(['A', 'B', 'C'])->order(static fn(): int => 1, ''));
    }

    public function testFollowsTheTurns(): void
    {
        self::assertSame('B', LoadBalancing::between(['A', 'B', 'C'])->order(static fn(): int => 2, '')[0]);
    }

    public function testCountsApartTheTurnsOfEachWayToShare(): void
    {
        $groups = [];
        $count = static function (string $group) use (&$groups): int {
            $groups[] = $group;

            return 1;
        };
        $balancing = LoadBalancing::between(['A', 'B']);

        $balancing->order($count, '');
        $balancing->weights([1, 1])->order($count, '');
        $balancing->apartFor('+225')->order($count, '');

        self::assertSame(['A B', 'A B weights 1 1', 'A B +225'], $groups);
    }

    public function testKeepsTheOrderOfAFailoverWithoutCounting(): void
    {
        $balancing = LoadBalancing::between(['A', 'B', 'C'])->failover();

        self::assertSame(['A', 'B', 'C'], $balancing->order(self::fail(...), ''));
    }

    public function testCountsNothingForASingleService(): void
    {
        self::assertSame(['A'], LoadBalancing::between(['A'])->order(self::fail(...), ''));
    }

    public function testKeepsTheServiceOfAPersonWithoutCounting(): void
    {
        $balancing = LoadBalancing::between(['A', 'B', 'C'])->sticky();
        $first = static fn(string $person): string => $balancing->order(self::fail(...), $person)[0];

        $people = array_map(static fn(int $number): string => "+2280000{$number}", range(1, 20));

        self::assertSame(array_map($first, $people), array_map($first, $people));
        self::assertCount(3, array_unique(array_map($first, $people)));
    }

    /** @param list<int> $weights */
    #[TestWith([[1]], 'too few')]
    #[TestWith([[1, 1, 1]], 'too many')]
    #[TestWith([[1, 0]], 'zero')]
    public function testRefusesWrongWeights(array $weights): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('weights() takes one number for each class, 1 or more');

        LoadBalancing::between(['A', 'B'])->weights($weights);
    }

    /** @param Closure(LoadBalancing): LoadBalancing $choose */
    #[DataProvider('twoChoices')]
    public function testKeepsOneChoice(Closure $choose, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        $choose(LoadBalancing::between(['A', 'B']));
    }

    /** @return iterable<string, array{Closure(LoadBalancing): LoadBalancing, string}> */
    public static function twoChoices(): iterable
    {
        yield 'failover and weights' => [
            static fn(LoadBalancing $one): LoadBalancing => $one->failover()->weights([1, 1]),
            'Keep one of failover() and weights()',
        ];
        yield 'weights and sticky' => [
            static fn(LoadBalancing $one): LoadBalancing => $one->weights([1, 1])->sticky(),
            'Keep one of weights() and sticky()',
        ];
        yield 'sticky and failover' => [
            static fn(LoadBalancing $one): LoadBalancing => $one->sticky()->failover(),
            'Keep one of sticky() and failover()',
        ];
    }
}
