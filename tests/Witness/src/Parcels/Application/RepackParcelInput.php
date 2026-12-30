<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Domain\ListOf;
use Witness\Parcels\Domain\ParcelLine;

final class RepackParcelInput
{
    /** @var list<ParcelLine> */
    #[ListOf(ParcelLine::class)]
    public array $lines;
}
