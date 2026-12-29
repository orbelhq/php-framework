<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

final readonly class Shelf
{
    private Counter $counter;

    public function __construct()
    {
        $this->counter = new Counter();
        $this->counter->next();
    }
}
