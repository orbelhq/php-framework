<?php

declare(strict_types=1);

namespace Exchange\Payments\Application;

use Orbel\Application\View;

final readonly class ServicesView extends View
{
    public function __construct(public string $payments, public string $rates) {}
}
