<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\OrderId;
use Orbel\Application\View;

final readonly class OrderView extends View
{
    public function __construct(public OrderId $id) {}
}
