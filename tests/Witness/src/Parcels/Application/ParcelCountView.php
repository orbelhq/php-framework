<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\View;

final readonly class ParcelCountView extends View
{
    public function __construct(public int $first, public int $second) {}
}
