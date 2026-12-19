<?php

declare(strict_types=1);

namespace Orbel\Tests\PHPStan\Data;

final class Limits
{
    public function __construct(int $a, int $b, int $c, int $d, int $e) {}

    public function parameters(int $a, int $b, int $c, int $d, int $e): int
    {
        return $a + $b + $c + $d + $e;
    }

    public function nesting(array $rows): int
    {
        $count = 0;

        foreach ($rows as $row) {
            if (is_array($row)) {
                foreach ($row as $cell) {
                    if ($cell !== null) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    public function complexity(mixed $a, mixed $b): bool
    {
        return ($a && $b) || ($a ?? $b) || ($a ? $b : $a) || $a === 1 && $b === 2 || $a === 3 && $b === 4 || $b;
    }

    public function lines(): int
    {
        $total = 0;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;
        $total++;

        return $total;
    }
}
