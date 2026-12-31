<?php

declare(strict_types=1);

namespace Florist\Statistics\Application;

use Orbel\Application\View;

final readonly class ShipmentCountView extends View
{
    public function __construct(public int $total) {}
}
