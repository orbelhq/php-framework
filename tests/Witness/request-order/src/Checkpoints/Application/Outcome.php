<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

enum Outcome: string
{
    case Done = 'done';
    case Refused = 'refused';
    case Failed = 'failed';
    case Slow = 'slow';
}
