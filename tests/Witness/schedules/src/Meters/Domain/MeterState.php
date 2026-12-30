<?php

declare(strict_types=1);

namespace Energy\Meters\Domain;

enum MeterState: string
{
    case Ready = 'ready';

    case Slow = 'slow';

    case Broken = 'broken';
}
