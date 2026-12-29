<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\View;

final readonly class UnwritableView extends View
{
    public function __construct(public string $text) {}
}
