<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use Closure;
use Orbel\Application\Caller;

/** Does what the test asks. */
final readonly class SellBread
{
    /** @param Closure(Caller, BreadId): void $sale */
    public function __construct(private Closure $sale) {}

    public function run(Caller $caller, BreadId $breadId): void
    {
        ($this->sale)($caller, $breadId);
    }
}
