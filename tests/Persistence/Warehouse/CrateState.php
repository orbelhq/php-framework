<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

enum CrateState: string
{
    case Open = 'open';

    case Closed = 'closed';
}
