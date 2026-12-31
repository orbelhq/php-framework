<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

/**
 * Says which service comes first, second, third, for the call number n. With the weights 3 and 1, the first ones of
 * four calls are A, A, B and A.
 *
 * @internal
 */
final readonly class WeightedRoundRobin
{
    /** @param non-empty-array<string, int> $weights by service */
    public function __construct(private array $weights) {}

    /** @return non-empty-list<string> the others take the calls of a service that stops, by their own weights */
    public function order(int $number): array
    {
        [$left, $order] = [$this->weights, []];

        do {
            $total = array_sum($left);
            $next = self::at($number % $total, $left);
            $order[] = $next;
            unset($left[$next]);
            $number = intdiv($number, $total);
        } while ($left !== []);

        return $order;
    }

    /**
     * Each service gains its weight at each step. The one that has the most is chosen, and pays for them all. The time
     * grows with the sum of the weights.
     *
     * @param non-empty-array<string, int> $weights
     */
    private static function at(int $place, array $weights): string
    {
        $gains = $weights;

        for ($step = 0; $step < $place; ++$step) {
            $chosen = self::highest($gains);

            foreach ($weights as $service => $weight) {
                $paid = $service === $chosen ? array_sum($weights) : 0;
                $gains[$service] = ($gains[$service] ?? 0) + $weight - $paid;
            }
        }

        return self::highest($gains);
    }

    /** @param non-empty-array<string, int> $gains */
    private static function highest(array $gains): string
    {
        return (string) array_search(max($gains), $gains, true);
    }
}
