<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\WantedLine;
use Orbel\Domain\ListOf;
use Orbel\Validation\Length;

final class PlaceOrderInput
{
    /** @var list<WantedLine> */
    #[ListOf(WantedLine::class)]
    #[Length(1, 100)]
    public array $lines;
}
