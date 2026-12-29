<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

final readonly class Carpenter
{
    public function __construct(public Hammer $hammer) {}
}
