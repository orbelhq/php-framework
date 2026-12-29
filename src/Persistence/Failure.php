<?php

declare(strict_types=1);

namespace Orbel\Persistence;

/** @internal */
enum Failure
{
    case Duplicate;

    /** Two transactions waited for each other: this one was cancelled, and can start again. */
    case Deadlock;

    case LockTimeout;

    case ConnectionLost;

    case WrongValue;

    case MissingTable;

    case Other;
}
