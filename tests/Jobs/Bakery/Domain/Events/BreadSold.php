<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery\Domain\Events;

use Orbel\Tests\Jobs\Bakery\BreadId;

final readonly class BreadSold
{
    public function __construct(public BreadId $breadId) {}
}
