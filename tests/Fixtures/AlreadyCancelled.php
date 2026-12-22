<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Domain\RefusedException;

final class AlreadyCancelled extends RefusedException
{
    public function __construct(int $order)
    {
        parent::__construct(sprintf('Order %d is already cancelled.', $order));
    }
}
