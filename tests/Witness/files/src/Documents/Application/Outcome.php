<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Paperwork\Documents\Domain\Errors\DocumentRefused;
use RuntimeException;

enum Outcome: string
{
    case Done = 'done';
    case Refused = 'refused';
    case Failed = 'failed';
    case Slow = 'slow';

    /** The last instruction of each action. */
    public function finish(): void
    {
        match ($this) {
            self::Done => null,
            self::Refused => throw DocumentRefused::always(),
            self::Failed => throw new RuntimeException('The action is broken.'),
            self::Slow => sleep(10),
        };
    }
}
