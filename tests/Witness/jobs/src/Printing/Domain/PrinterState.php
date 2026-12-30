<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

enum PrinterState: string
{
    case Ready = 'ready';
    case Jammed = 'jammed';
    case Locked = 'locked';
}
