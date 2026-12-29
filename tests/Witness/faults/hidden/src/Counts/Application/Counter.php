<?php

declare(strict_types=1);

namespace Hidden\Counts\Application;

abstract class Counter
{
    private int $total = 0;

    protected function next(): int
    {
        return ++$this->total;
    }
}
