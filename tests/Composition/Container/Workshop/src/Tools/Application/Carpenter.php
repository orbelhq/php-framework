<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

use Orbel\Application\Caller;

final readonly class Carpenter
{
    public function __construct(public Hammer $hammer) {}

    public function run(Caller $caller): string
    {
        return $this->hammer::class;
    }
}
