<?php

declare(strict_types=1);

namespace StaticVariable\Counts\Application;

use Orbel\Application\Caller;

final readonly class ShowCount
{
    public function run(Caller $caller): CountView
    {
        static $total = 0;

        return new CountView(++$total);
    }
}
