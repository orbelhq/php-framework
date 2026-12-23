<?php

declare(strict_types=1);

namespace Orbel\Fixtures\PHPStan;

final class Measured
{
    public function __construct(int $first, int $second, int $third, int $fourth) {}

    public function atTheLimits(int $first, int $second, int $third): int
    {
        $total = $first;

        if ($second > 0) {
            $total += $second;
        }

        foreach ([1, 2] as $step) {
            if ($step === $third) {
                ++$total;
            }
        }

        ++$total;
        ++$total;
        ++$total;
        ++$total;
        ++$total;

        return $total
            + 0;
    }

    public function parameters(int $first, int $second, int $third, int $fourth): int
    {
        return $first + $second + $third + $fourth;
    }

    public function complexity(int $value): string
    {
        return match ($value) {
            1 => 'one',
            2 => 'two',
            3 => 'three',
            4 => 'four',
            5 => 'five',
            default => 'many',
        };
    }

    public function switchCases(int $value): string
    {
        switch ($value) {
            case 1:
                return 'one';
            case 2:
                return 'two';
            case 3:
                return 'three';
            case 4:
                return 'four';
            case 5:
                return 'five';
            default:
                return 'many';
        }
    }

    /**
     * @param list<list<int>> $rows
     */
    public function nesting(array $rows): int
    {
        foreach ($rows as $row) {
            foreach ($row as $value) {
                if ($value > 0) {
                    return $value;
                }
            }
        }

        return 0;
    }

    /**
     * @param list<int> $values
     *
     * @return list<int>
     */
    public function closureNesting(array $values): array
    {
        return array_map(static function (int $value): int {
            if ($value > 0) {
                if ($value < 9) {
                    return $value;
                }
            }

            return 0;
        }, $values);
    }

    public function statements(): int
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

        return $total;
    }

    public function lines(): int
    {
        $total = 1;

        return $total
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1
            + 1;
    }
}

function emptyFunction(): void {}

function branching(int $value): bool
{
    return $value === 1 || $value === 2 || $value === 3 || $value === 4 || $value === 5 || $value === 6;
}
