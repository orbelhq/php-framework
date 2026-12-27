<?php

declare(strict_types=1);

namespace Acme;

final class Clock
{
    private int $offset = 0;

    public function now(int $shift = 0): int
    {
        return $this->offset + $shift;
    }
}
