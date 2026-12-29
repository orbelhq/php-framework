<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

final class Counter implements Hammer
{
    private int $total = 0;

    public function next(): int
    {
        return ++$this->total;
    }
}
