<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use DateTimeInterface;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class Shelving extends View
{
    /** @param list<DateTimeInterface> $cleaned */
    public function __construct(
        #[ListOf(DateTimeInterface::class)]
        public array $cleaned,
    ) {}
}
