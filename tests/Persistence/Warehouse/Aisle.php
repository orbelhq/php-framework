<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class Aisle extends View
{
    /** @param list<Slot> $slots */
    public function __construct(
        public string $id,
        #[ListOf(Slot::class)]
        public array $slots,
    ) {}
}
