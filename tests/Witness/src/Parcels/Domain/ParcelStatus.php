<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

enum ParcelStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
