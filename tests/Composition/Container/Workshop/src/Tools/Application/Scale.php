<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

use LogicException;

final class Scale
{
    private int $weight {
        get {
            static $weighings = 0;

            return ++$weighings;
        }
    }

    public function __construct()
    {
        if ($this->weight === 0) {
            throw new LogicException('Nothing is on the scale.');
        }
    }
}
