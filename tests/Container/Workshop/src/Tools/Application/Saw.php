<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

abstract readonly class Saw
{
    public function __construct()
    {
        static $saws = 0;
        ++$saws;
    }
}
