<?php

declare(strict_types=1);

namespace Orbel\Fixtures\PHPStan;

final class Small
{
    /**
     * @param list<int> $values
     *
     * @return list<int>
     */
    public function doubled(array $values): array
    {
        return array_map(static fn(int $value): int => $value * 2, $values);
    }
}
