<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

abstract readonly class Drill
{
    public function __construct()
    {
        self::count();
    }

    private static function count(): void
    {
        static $drills = 0;
        ++$drills;
    }
}
