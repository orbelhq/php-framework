<?php

declare(strict_types=1);

namespace StaticVariable\Counts\Application;

use Orbel\Application\View;

final readonly class CountView extends View
{
    public function __construct(public int $total) {}
}
