<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

final readonly class Bench
{
    private CordlessDrill $drill;

    public function __construct()
    {
        $this->drill = new CordlessDrill();
        $this->drill->start();
    }
}
