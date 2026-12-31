<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

enum OrderStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
