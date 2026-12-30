<?php

declare(strict_types=1);

namespace Printshop\Orders\Application;

use Orbel\Application\View;
use Printshop\Orders\Domain\OrderId;

final readonly class OrderView extends View
{
    public function __construct(public OrderId $id, public int $noteCount) {}
}
